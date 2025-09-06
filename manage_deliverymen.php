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
$deliveryman_search = isset($_GET['deliveryman_search']) ? $_GET['deliveryman_search'] : '';

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Add Delivery Man
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_deliveryman'])) {
    $name = $_POST['deliveryman_name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $district = $_POST['district'];
    $phone = $_POST['phone'];
    $vehicle_type = $_POST['vehicle_type'];
    $vehicle_brand = $_POST['vehicle_brand'];
    $vehicle_number = $_POST['vehicle_number'];
    $image_path = NULL;

    // Check if passwords match
    if ($password !== $confirm_password) {
        $_SESSION['error_message'] = "Passwords do not match";
    } else {
        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $image = $_FILES['image'];
            $image_name = uniqid() . '_' . basename($image['name']);
            $image_path = $upload_dir . $image_name;
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            if (in_array($image['type'], $allowed_types) && $image['size'] <= 2000000) { // 2MB limit
                move_uploaded_file($image['tmp_name'], $image_path);
            } else {
                $_SESSION['error_message'] = "Invalid image or file too large";
            }
        }

        if (!isset($_SESSION['error_message'])) {
            // Hash the password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO deliverymen (name, email, password, district, phone, image, vehicle_type, vehicle_brand, vehicle_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssss", $name, $email, $hashed_password, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Delivery Man added successfully!";
            } else {
                $_SESSION['error_message'] = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
    header("Location: manage_deliverymen.php" . ($deliveryman_search ? "?deliveryman_search=" . urlencode($deliveryman_search) : ""));
    exit();
}

// Update Delivery Man
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_deliveryman'])) {
    $id = $_POST['deliveryman_id'];
    $name = $_POST['deliveryman_name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $district = $_POST['district'];
    $phone = $_POST['phone'];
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
                $stmt = $conn->prepare("UPDATE deliverymen SET name = ?, email = ?, password = ?, district = ?, phone = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("sssssssssi", $name, $email, $hashed_password, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            } else {
                $stmt = $conn->prepare("UPDATE deliverymen SET name = ?, email = ?, district = ?, phone = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("ssssssssi", $name, $email, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            }
            
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Delivery Man updated successfully!";
            } else {
                $_SESSION['error_message'] = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
    header("Location: manage_deliverymen.php" . ($deliveryman_search ? "?deliveryman_search=" . urlencode($deliveryman_search) : ""));
    exit();
}

// Delete Delivery Man
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_deliveryman'])) {
    $id = $_POST['deliveryman_id'];
    // Delete image file if exists
    $stmt = $conn->prepare("SELECT image FROM deliverymen WHERE id = ?");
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
    
    $stmt = $conn->prepare("DELETE FROM deliverymen WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Delivery Man deleted successfully!";
    } else {
        $_SESSION['error_message'] = "Error: " . $conn->error;
    }
    $stmt->close();
    header("Location: manage_deliverymen.php" . ($deliveryman_search ? "?deliveryman_search=" . urlencode($deliveryman_search) : ""));
    exit();
}

$districts = ['Colombo', 'Gampaha', 'Kalutara', 'Kandy', 'Matale', 'Nuwara Eliya', 'Galle', 'Matara', 'Hambantota', 'Jaffna', 'Kilinochchi', 'Mannar', 'Vavuniya', 'Mullaitivu', 'Batticaloa', 'Ampara', 'Trincomalee', 'Kurunegala', 'Puttalam', 'Anuradhapura', 'Polonnaruwa', 'Badulla', 'Moneragala', 'Ratnapura', 'Kegalle'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Delivery Men - GlamGo</title>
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
        .deliveryman-image {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 50%;
            border: 1px solid #e5e7eb;
        }
        .status-confirm {
            background-color: #f0ad4e;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-on-the-way {
            background-color: #5cb85c;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
        }
        .status-complete {
            background-color: #0275d8;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            text-align: center;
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Delivery Men</h2>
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
            <!-- Add Delivery Man -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Delivery Man</h3>
                <form method="POST" action="" enctype="multipart/form-data" class="modal-grid">
                    <div class="mb-4">
                        <label for="deliveryman_name" class="form-label">Name</label>
                        <input type="text" name="deliveryman_name" class="form-input" required>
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
                        <label for="district" class="form-label">District</label>
                        <select name="district" class="form-select" required>
                            <?php
                            foreach ($districts as $district) {
                                echo "<option value='$district'>" . htmlspecialchars($district) . "</option>";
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
                        <button type="submit" name="add_deliveryman" class="action-button w-full">Add Delivery Man</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Search Delivery Men -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Delivery Men</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="deliveryman_search" class="form-input" value="<?php echo htmlspecialchars($deliveryman_search); ?>" placeholder="Search by name or email...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Delivery Men</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Image</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>District</th>
                            <th>Vehicle Type</th>
                            <th>Vehicle Brand</th>
                            <th>Vehicle Number</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $deliveryman_query = "SELECT * FROM deliverymen";
                        if (!empty($deliveryman_search)) {
                            $deliveryman_query .= " WHERE name LIKE ? OR email LIKE ?";
                            $stmt = $conn->prepare($deliveryman_query);
                            $search_term = "%" . $deliveryman_search . "%";
                            $stmt->bind_param("ss", $search_term, $search_term);
                        } else {
                            $stmt = $conn->prepare($deliveryman_query);
                        }
                        $stmt->execute();
                        $deliverymen = $stmt->get_result();
                        while ($deliveryman = $deliverymen->fetch_assoc()) {
                            echo "<tr class='table-row-hover'>";
                            echo "<td>";
                            if (!empty($deliveryman['image'])) {
                                echo "<img src='" . htmlspecialchars($deliveryman['image']) . "' alt='Profile' class='deliveryman-image'>";
                            } else {
                                echo "<span class='text-gray-600'>No Image</span>";
                            }
                            echo "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['name']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['email']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['phone']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['district']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['vehicle_type']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['vehicle_brand']) . "</td>";
                            echo "<td>" . htmlspecialchars($deliveryman['vehicle_number']) . "</td>";
                            echo "<td class='flex space-x-2'>";
                            echo "<button onclick='openModal(\"update-deliveryman-{$deliveryman['id']}\")' class='update-button'>Update</button>";
                            echo "<form method='POST' action='' class='inline'>
                                    <input type='hidden' name='deliveryman_id' value='{$deliveryman['id']}'>
                                    <button type='submit' name='delete_deliveryman' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this delivery man?\")'>Delete</button>
                                  </form>";
                            echo "</td>";
                            echo "</tr>";

                            // Update Modal
                            echo "<div id='update-deliveryman-{$deliveryman['id']}' class='modal'>";
                            echo "<div class='modal-content relative'>";
                            echo "<span class='close-button' onclick='closeModal(\"update-deliveryman-{$deliveryman['id']}\")'>×</span>";
                            echo "<h3 class='text-2xl font-semibold text-gray-800 mb-6'>Update Delivery Man</h3>";
                            echo "<form method='POST' action='' enctype='multipart/form-data' class='modal-grid'>";
                            echo "<input type='hidden' name='deliveryman_id' value='{$deliveryman['id']}'>";
                            echo "<input type='hidden' name='current_image' value='" . htmlspecialchars($deliveryman['image']) . "'>";
                            echo "<div class='mb-4'>
                                    <label for='deliveryman_name-{$deliveryman['id']}' class='form-label'>Name</label>
                                    <input type='text' name='deliveryman_name' id='deliveryman_name-{$deliveryman['id']}' value='" . htmlspecialchars($deliveryman['name']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='email-{$deliveryman['id']}' class='form-label'>Email</label>
                                    <input type='email' name='email' id='email-{$deliveryman['id']}' value='" . htmlspecialchars($deliveryman['email']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='phone-{$deliveryman['id']}' class='form-label'>Phone Number</label>
                                    <input type='tel' name='phone' id='phone-{$deliveryman['id']}' value='" . htmlspecialchars($deliveryman['phone']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='password-{$deliveryman['id']}' class='form-label'>New Password (Leave blank to keep current)</label>
                                    <input type='password' name='password' id='password-{$deliveryman['id']}' class='form-input'>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='confirm_password-{$deliveryman['id']}' class='form-label'>Re-enter New Password</label>
                                    <input type='password' name='confirm_password' id='confirm_password-{$deliveryman['id']}' class='form-input'>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='district-{$deliveryman['id']}' class='form-label'>District</label>
                                    <select name='district' id='district-{$deliveryman['id']}' class='form-select' required>";
                            foreach ($districts as $district) {
                                $selected = $district == $deliveryman['district'] ? 'selected' : '';
                                echo "<option value='$district' $selected>" . htmlspecialchars($district) . "</option>";
                            }
                            echo "</select></div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_type-{$deliveryman['id']}' class='form-label'>Vehicle Type</label>
                                    <select name='vehicle_type' id='vehicle_type-{$deliveryman['id']}' class='form-select' required>
                                        <option value='bike' " . ($deliveryman['vehicle_type'] == 'bike' ? 'selected' : '') . ">Bike</option>
                                        <option value='threewheel' " . ($deliveryman['vehicle_type'] == 'threewheel' ? 'selected' : '') . ">Threewheel</option>
                                        <option value='car' " . ($deliveryman['vehicle_type'] == 'car' ? 'selected' : '') . ">Car</option>
                                        <option value='van' " . ($deliveryman['vehicle_type'] == 'van' ? 'selected' : '') . ">Van</option>
                                    </select>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_brand-{$deliveryman['id']}' class='form-label'>Vehicle Brand</label>
                                    <input type='text' name='vehicle_brand' id='vehicle_brand-{$deliveryman['id']}' value='" . htmlspecialchars($deliveryman['vehicle_brand']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='vehicle_number-{$deliveryman['id']}' class='form-label'>Vehicle Number</label>
                                    <input type='text' name='vehicle_number' id='vehicle_number-{$deliveryman['id']}' value='" . htmlspecialchars($deliveryman['vehicle_number']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='image-{$deliveryman['id']}' class='form-label'>Profile Image</label>";
                            if (!empty($deliveryman['image'])) {
                                echo "<img src='" . htmlspecialchars($deliveryman['image']) . "' alt='Current Profile' class='deliveryman-image mb-2'>";
                            }
                            echo "<input type='file' name='image' id='image-{$deliveryman['id']}' accept='image/jpeg,image/png,image/gif' class='form-file'>
                                  </div>";
                            echo "<div class='col-span-2'>
                                    <button type='submit' name='update_deliveryman' class='update-button w-full'>Update Delivery Man</button>
                                  </div>";
                            echo "</form>";
                            echo "</div>";
                            echo "</div>";
                        }
                        $deliverymen->free();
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