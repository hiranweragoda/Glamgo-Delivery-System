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
$error = null;
$success = null;

// Handle search parameters
$staff_search = isset($_GET['staff_search']) ? $_GET['staff_search'] : '';

// Add Staff
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_staff'])) {
    $name = $_POST['staff_name'];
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
        $error = "Passwords do not match";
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
                $error = "Invalid image or file too large";
            }
        }

        if (!isset($error)) {
            // Hash the password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO staff (name, email, password, district, phone, image, vehicle_type, vehicle_brand, vehicle_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssss", $name, $email, $hashed_password, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number);
            if ($stmt->execute()) {
                header("Location: manage_staff.php" . ($staff_search ? "?staff_search=" . urlencode($staff_search) : ""));
            } else {
                $error = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Update Staff
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_staff'])) {
    $id = $_POST['staff_id'];
    $name = $_POST['staff_name'];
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
        $error = "Passwords do not match";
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
                $error = "Invalid image or file too large";
            }
        }

        if (!isset($error)) {
            // Only update password if provided
            if ($password) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE staff SET name = ?, email = ?, password = ?, district = ?, phone = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("sssssssssi", $name, $email, $hashed_password, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            } else {
                $stmt = $conn->prepare("UPDATE staff SET name = ?, email = ?, district = ?, phone = ?, image = ?, vehicle_type = ?, vehicle_brand = ?, vehicle_number = ? WHERE id = ?");
                $stmt->bind_param("ssssssssi", $name, $email, $district, $phone, $image_path, $vehicle_type, $vehicle_brand, $vehicle_number, $id);
            }
            
            if ($stmt->execute()) {
                header("Location: manage_staff.php" . ($staff_search ? "?staff_search=" . urlencode($staff_search) : ""));
            } else {
                $error = "Error: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Delete Staff
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_staff'])) {
    $id = $_POST['staff_id'];
    // Delete image file if exists
    $stmt = $conn->prepare("SELECT image FROM staff WHERE id = ?");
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
    
    $stmt = $conn->prepare("DELETE FROM staff WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: manage_staff.php" . ($staff_search ? "?staff_search=" . urlencode($staff_search) : ""));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Staff - GlamGo</title>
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
        .update-button {
            background: linear-gradient(to right, #16a34a, #22c55e);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .update-button:hover {
            background: linear-gradient(to right, #15803d, #16a34a);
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
        .table-image {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 4px;
        }
        .no-image {
            width: 64px;
            height: 64px;
            border-radius: 4px;
            background-color: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-size: 0.875rem;
        }
        .modal {
            display: none;
            position: fixed;
            z-index: 50;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4);
        }
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 12px;
            width: 80vw;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.2);
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }
        .close:hover,
        .close:focus {
            color: black;
            text-decoration: none;
            cursor: pointer;
        }
        .modal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }
    </style>
    <script>
        function openModal(modalId) {
            document.getElementById(modalId).style.display = "block";
        }
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = "none";
        }
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target == modal) {
                    modal.style.display = "none";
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Staff</h2>
        <?php if (isset($error) && $error !== null): ?>
            <div class="alert-error fade-in" role="alert">
                <p><?php echo htmlspecialchars($error); ?></p>
            </div>
        <?php endif; ?>
        <div class="grid grid-cols-1 gap-6 mb-10">
            <!-- Add Staff -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Staff</h3>
                <form method="POST" action="" enctype="multipart/form-data" class="modal-grid">
                    <div class="mb-4">
                        <label for="staff_name" class="form-label">Name</label>
                        <input type="text" name="staff_name" id="staff_name" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" name="email" id="email" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" name="phone" id="phone" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" name="password" id="password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Re-enter Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="district" class="form-label">District</label>
                        <select name="district" id="district" class="form-select" required>
                            <?php
                            $districts = ['Colombo', 'Gampaha', 'Kalutara', 'Kandy', 'Matale', 'Nuwara Eliya', 'Galle', 'Matara', 'Hambantota', 'Jaffna', 'Kilinochchi', 'Mannar', 'Vavuniya', 'Mullaitivu', 'Batticaloa', 'Ampara', 'Trincomalee', 'Kurunegala', 'Puttalam', 'Anuradhapura', 'Polonnaruwa', 'Badulla', 'Moneragala', 'Ratnapura', 'Kegalle'];
                            foreach ($districts as $district) {
                                echo "<option value='$district'>" . htmlspecialchars($district) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_type" class="form-label">Vehicle Type</label>
                        <select name="vehicle_type" id="vehicle_type" class="form-select" required>
                            <option value="bike">Bike</option>
                            <option value="threewheel">Threewheel</option>
                            <option value="car">Car</option>
                            <option value="van">Van</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_brand" class="form-label">Vehicle Brand</label>
                        <input type="text" name="vehicle_brand" id="vehicle_brand" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="vehicle_number" class="form-label">Vehicle Number</label>
                        <input type="text" name="vehicle_number" id="vehicle_number" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="image" class="form-label">Profile Image</label>
                        <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/gif" class="form-file">
                    </div>
                    <div class="col-span-2">
                        <button type="submit" name="add_staff" class="action-button w-full">Add Staff</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Search Staff -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Staff</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="staff_search" class="form-input" value="<?php echo htmlspecialchars($staff_search); ?>" placeholder="Search by staff name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Staff</h3>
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
                        $staff_query = "SELECT * FROM staff";
                        if (!empty($staff_search)) {
                            $staff_query .= " WHERE name LIKE ?";
                            $stmt = $conn->prepare($staff_query);
                            $search_term = "%" . $staff_search . "%";
                            $stmt->bind_param("s", $search_term);
                        } else {
                            $stmt = $conn->prepare($staff_query);
                        }
                        $stmt->execute();
                        $staff = $stmt->get_result();
                        while ($staff_member = $staff->fetch_assoc()) {
                            echo "<tr class='table-row-hover'>";
                            echo "<td>";
                            if (!empty($staff_member['image'])) {
                                echo "<img src='{$staff_member['image']}' alt='Profile' class='table-image'>";
                            } else {
                                echo "<div class='no-image'>No Image</div>";
                            }
                            echo "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['name']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['email']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['phone']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['district']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['vehicle_type']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['vehicle_brand']) . "</td>";
                            echo "<td>" . htmlspecialchars($staff_member['vehicle_number']) . "</td>";
                            echo "<td>";
                            echo "<form method='POST' action='' class='inline'>
                                    <input type='hidden' name='staff_id' value='{$staff_member['id']}'>
                                    <button type='submit' name='delete_staff' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this staff member?\")'>Delete</button>
                                  </form>";
                            echo "<button onclick='openModal(\"update-staff-modal-{$staff_member['id']}\")' class='update-button ml-2'>Update</button>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        $staff->free();
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Staff Update Modals -->
        <?php
        $stmt = $conn->prepare("SELECT * FROM staff");
        $stmt->execute();
        $staff = $stmt->get_result();
        if ($staff) {
            while ($staff_member = $staff->fetch_assoc()) {
                ?>
                <div id="update-staff-modal-<?php echo $staff_member['id']; ?>" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('update-staff-modal-<?php echo $staff_member['id']; ?>')">×</span>
                        <h3 class="text-2xl font-semibold text-gray-800 mb-6">Update Staff</h3>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <input type="hidden" name="staff_id" value="<?php echo $staff_member['id']; ?>">
                            <input type="hidden" name="current_image" value="<?php echo htmlspecialchars($staff_member['image']); ?>">
                            <div class="mb-4">
                                <label for="staff_name" class="form-label">Name</label>
                                <input type="text" name="staff_name" value="<?php echo htmlspecialchars($staff_member['name']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" name="email" value="<?php echo htmlspecialchars($staff_member['email']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($staff_member['phone']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="password" class="form-label">New Password (Leave blank to keep current)</label>
                                <input type="password" name="password" class="form-input">
                            </div>
                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Re-enter New Password</label>
                                <input type="password" name="confirm_password" class="form-input">
                            </div>
                            <div class="mb-4">
                                <label for="district" class="form-label">District</label>
                                <select name="district" class="form-select" required>
                                    <?php
                                    foreach ($districts as $district) {
                                        $selected = $district == $staff_member['district'] ? 'selected' : '';
                                        echo "<option value='$district' $selected>$district</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="vehicle_type" class="form-label">Vehicle Type</label>
                                <select name="vehicle_type" class="form-select" required>
                                    <option value="bike" <?php echo $staff_member['vehicle_type'] == 'bike' ? 'selected' : ''; ?>>Bike</option>
                                    <option value="threewheel" <?php echo $staff_member['vehicle_type'] == 'threewheel' ? 'selected' : ''; ?>>Threewheel</option>
                                    <option value="car" <?php echo $staff_member['vehicle_type'] == 'car' ? 'selected' : ''; ?>>Car</option>
                                    <option value="van" <?php echo $staff_member['vehicle_type'] == 'van' ? 'selected' : ''; ?>>Van</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="vehicle_brand" class="form-label">Vehicle Brand</label>
                                <input type="text" name="vehicle_brand" value="<?php echo htmlspecialchars($staff_member['vehicle_brand']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="vehicle_number" class="form-label">Vehicle Number</label>
                                <input type="text" name="vehicle_number" value="<?php echo htmlspecialchars($staff_member['vehicle_number']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="image" class="form-label">Profile Image</label>
                                <?php if (!empty($staff_member['image'])) { ?>
                                    <p class="text-sm text-gray-600 mt-1">Current: <img src="<?php echo htmlspecialchars($staff_member['image']); ?>" alt="Current photo" class="table-image mt-1"></p>
                                <?php } else { ?>
                                    <p class="text-sm text-gray-600 mt-1">Current: <div class="no-image mt-1">No Image</div></p>
                                <?php } ?>
                                <input type="file" name="image" accept="image/jpeg,image/png,image/gif" class="form-file">
                            </div>
                            <button type="submit" name="update_staff" class="action-button">Update Staff</button>
                        </form>
                    </div>
                </div>
                <?php
            }
            $staff->free();
        }
        $stmt->close();
        ?>
    </section>
</body>
</html>
<?php
$conn->close();
?>