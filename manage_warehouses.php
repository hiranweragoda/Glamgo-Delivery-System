<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Initialize success and error messages
$success_message = '';
$error_message = '';

// Handle search parameters
$warehouse_search = isset($_GET['warehouse_search']) ? $_GET['warehouse_search'] : '';

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Add Warehouse
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_warehouse'])) {
    $name = $_POST['warehouse_name'];
    $address = $_POST['address'];
    $district = $_POST['district'];

    $stmt = $conn->prepare("INSERT INTO warehouses (name, address, district) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sss", $name, $address, $district);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Warehouse added successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to add warehouse: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Database error: " . $conn->error;
    }
    header("Location: manage_warehouses.php" . ($warehouse_search ? "?warehouse_search=" . urlencode($warehouse_search) : ""));
    exit();
}

// Update Warehouse
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_warehouse'])) {
    $id = $_POST['warehouse_id'];
    $name = $_POST['warehouse_name'];
    $address = $_POST['address'];
    $district = $_POST['district'];

    $stmt = $conn->prepare("UPDATE warehouses SET name = ?, address = ?, district = ? WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("sssi", $name, $address, $district, $id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Warehouse updated successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to update warehouse: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Database error: " . $conn->error;
    }
    header("Location: manage_warehouses.php" . ($warehouse_search ? "?warehouse_search=" . urlencode($warehouse_search) : ""));
    exit();
}

// Delete Warehouse
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_warehouse'])) {
    $id = $_POST['warehouse_id'];

    $stmt = $conn->prepare("DELETE FROM warehouses WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Warehouse deleted successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to delete warehouse: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Database error: " . $conn->error;
    }
    header("Location: manage_warehouses.php" . ($warehouse_search ? "?warehouse_search=" . urlencode($warehouse_search) : ""));
    exit();
}

// Add Warehouses for All Districts
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_all_warehouses'])) {
    $base_name = $_POST['base_name'];
    $base_address = $_POST['base_address'];
    $districts = ['Colombo', 'Gampaha', 'Kalutara', 'Kandy', 'Matale', 'Nuwara Eliya', 'Galle', 'Matara', 'Hambantota', 'Jaffna', 'Kilinochchi', 'Mannar', 'Vavuniya', 'Mullaitivu', 'Batticaloa', 'Ampara', 'Trincomalee', 'Kurunegala', 'Puttalam', 'Anuradhapura', 'Polonnaruwa', 'Badulla', 'Moneragala', 'Ratnapura', 'Kegalle'];

    $stmt = $conn->prepare("INSERT INTO warehouses (name, address, district) VALUES (?, ?, ?)");
    if ($stmt) {
        $conn->begin_transaction();
        try {
            foreach ($districts as $district) {
                $full_name = $base_name . ' ' . $district;
                $full_address = $base_address . ' ' . $district;
                $stmt->bind_param("sss", $full_name, $full_address, $district);
                $stmt->execute();
            }
            $conn->commit();
            $_SESSION['success_message'] = "Warehouses added for all districts!";
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_message'] = "Failed to add warehouses: " . $e->getMessage();
        }
        $stmt->close();
    } else {
        $_SESSION['error_message'] = "Database error: " . $conn->error;
    }
    header("Location: manage_warehouses.php" . ($warehouse_search ? "?warehouse_search=" . urlencode($warehouse_search) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Warehouses - GlamGo</title>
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
        .main-warehouse {
            background-color: #f1e7e9;
            font-weight: 600;
        }
    </style>
    <script>
        function toggleUpdateForm(id) {
            const form = document.getElementById(id);
            form.style.display = form.style.display === "none" ? "block" : "none";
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Warehouses</h2>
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
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
            <!-- Add Single Warehouse -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Warehouse</h3>
                <form method="POST" action="">
                    <div class="mb-4">
                        <label for="warehouse_name" class="form-label">Warehouse Name</label>
                        <input type="text" name="warehouse_name" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="address" class="form-label">Address</label>
                        <input type="text" name="address" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="district" class="form-label">District</label>
                        <select name="district" class="form-select" required>
                            <?php
                            $districts = ['Colombo', 'Gampaha', 'Kalutara', 'Kandy', 'Matale', 'Nuwara Eliya', 'Galle', 'Matara', 'Hambantota', 'Jaffna', 'Kilinochchi', 'Mannar', 'Vavuniya', 'Mullaitivu', 'Batticaloa', 'Ampara', 'Trincomalee', 'Kurunegala', 'Puttalam', 'Anuradhapura', 'Polonnaruwa', 'Badulla', 'Moneragala', 'Ratnapura', 'Kegalle'];
                            foreach ($districts as $district) {
                                echo "<option value='$district'>" . htmlspecialchars($district) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <button type="submit" name="add_warehouse" class="action-button">Add Warehouse</button>
                </form>
            </div>

            <!-- Add Warehouses for All Districts -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add Warehouses for All Districts</h3>
                <form method="POST" action="">
                    <div class="mb-4">
                        <label for="base_name" class="form-label">Base Warehouse Name</label>
                        <input type="text" name="base_name" class="form-input" required placeholder="e.g., Warehouse">
                    </div>
                    <div class="mb-4">
                        <label for="base_address" class="form-label">Base Address</label>
                        <input type="text" name="base_address" class="form-input" required placeholder="e.g., Main St">
                    </div>
                    <button type="submit" name="add_all_warehouses" class="action-button" onclick="return confirm('Are you sure you want to add warehouses for all districts?')">Add All Warehouses</button>
                </form>
            </div>
        </div>

        <!-- Search Warehouses -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Warehouses</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="warehouse_search" class="form-input" value="<?php echo htmlspecialchars($warehouse_search); ?>" placeholder="Search by warehouse name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Warehouses</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Name</th>
                            <th>Address</th>
                            <th>District</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $warehouse_query = "SELECT * FROM warehouses";
                        if (!empty($warehouse_search)) {
                            $warehouse_query .= " WHERE name LIKE ?";
                            $stmt = $conn->prepare($warehouse_query);
                            $search_term = "%" . $warehouse_search . "%";
                            $stmt->bind_param("s", $search_term);
                        } else {
                            $stmt = $conn->prepare($warehouse_query);
                        }
                        $stmt->execute();
                        $warehouses = $stmt->get_result();
                        while ($warehouse = $warehouses->fetch_assoc()) {
                            $isMainWarehouse = ($warehouse['district'] === 'Colombo');
                            echo "<tr class='table-row-hover " . ($isMainWarehouse ? 'main-warehouse' : '') . "'>";
                            echo "<td>" . ($isMainWarehouse ? '<span>Main Warehouse: </span>' : '') . htmlspecialchars($warehouse['name']) . "</td>";
                            echo "<td>" . htmlspecialchars($warehouse['address']) . "</td>";
                            echo "<td>" . htmlspecialchars($warehouse['district']) . "</td>";
                            echo "<td>";
                            echo "<form method='POST' action='' class='inline'>
                                    <input type='hidden' name='warehouse_id' value='{$warehouse['id']}'>
                                    <button type='submit' name='delete_warehouse' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this warehouse?\")'>Delete</button>
                                  </form>";
                            echo "<button onclick='toggleUpdateForm(\"update-warehouse-{$warehouse['id']}\")' class='update-button ml-2'>Update</button>";
                            echo "</td>";
                            echo "</tr>";
                            echo "<tr id='update-warehouse-{$warehouse['id']}' style='display:none;'>";
                            echo "<td colspan='4' class='bg-gray-50 p-4'>";
                            echo "<form method='POST' action='' class='p-4 rounded'>";
                            echo "<input type='hidden' name='warehouse_id' value='{$warehouse['id']}'>";
                            echo "<div class='mb-4'>
                                    <label for='warehouse_name' class='form-label'>Warehouse Name</label>
                                    <input type='text' name='warehouse_name' value='" . htmlspecialchars($warehouse['name']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='address' class='form-label'>Address</label>
                                    <input type='text' name='address' value='" . htmlspecialchars($warehouse['address']) . "' class='form-input' required>
                                  </div>";
                            echo "<div class='mb-4'>
                                    <label for='district' class='form-label'>District</label>
                                    <select name='district' class='form-select' required>";
                            foreach ($districts as $district) {
                                $selected = $district == $warehouse['district'] ? 'selected' : '';
                                echo "<option value='$district' $selected>" . htmlspecialchars($district) . "</option>";
                            }
                            echo "</select></div>";
                            echo "<button type='submit' name='update_warehouse' class='action-button'>Update Warehouse</button>";
                            echo "</form>";
                            echo "</td>";
                            echo "</tr>";
                        }
                        $warehouses->free();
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