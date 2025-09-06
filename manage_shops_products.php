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

// Check for messages in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Handle search parameters
$shop_search = isset($_GET['shop_search']) ? $_GET['shop_search'] : '';
$product_search = isset($_GET['product_search']) ? $_GET['product_search'] : '';

// Function to handle file uploads
function uploadFile($file, $target_dir = "Uploads/", $prefix = "") {
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload error: " . $file['error']);
    }
    $allowed_types = ['image/jpeg', 'image/png'];
    $max_size = 5 * 1024 * 1024; // 5MB
    if (!in_array($file['type'], $allowed_types)) {
        throw new Exception("Invalid file type. Only JPEG and PNG are allowed.");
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

// Add Shop
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_shop'])) {
    $name = $_POST['shop_name'];
    $address = $_POST['address'];
    $district = $_POST['district'];
    $phone = isset($_POST['phone']) && !empty($_POST['phone']) ? $_POST['phone'] : NULL;
    
    try {
        $photo = NULL;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $photo = uploadFile($_FILES['photo'], "Uploads/", "shop_");
        }

        $stmt = $conn->prepare("INSERT INTO shops (name, address, district, phone, photo) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssss", $name, $address, $district, $phone, $photo);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Shop added successfully!";
            } else {
                throw new Exception("Failed to add shop: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}

// Update Shop
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_shop'])) {
    $id = $_POST['shop_id'];
    $name = $_POST['shop_name'];
    $address = $_POST['address'];
    $district = $_POST['district'];
    $phone = isset($_POST['phone']) && !empty($_POST['phone']) ? $_POST['phone'] : NULL;
    
    try {
        $photo = isset($_POST['existing_photo']) ? $_POST['existing_photo'] : NULL;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $photo = uploadFile($_FILES['photo'], "Uploads/", "shop_");
        }

        $stmt = $conn->prepare("UPDATE shops SET name = ?, address = ?, district = ?, phone = ?, photo = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("sssssi", $name, $address, $district, $phone, $photo, $id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Shop updated successfully!";
            } else {
                throw new Exception("Failed to update shop: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}

// Delete Shop
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_shop'])) {
    $id = $_POST['shop_id'];

    try {
        $stmt = $conn->prepare("DELETE FROM shops WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Shop deleted successfully!";
            } else {
                throw new Exception("Failed to delete shop: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}

// Add Product with Notification
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_product'])) {
    $name = $_POST['product_name'];
    $price = $_POST['price'];
    $quantity = $_POST['quantity'] ?? 0;
    $stock_type = $_POST['stock_type'] ?? 'in_stock';
    $sold_count = $_POST['sold_count'] ?? 0;
    $shop_id = $_POST['shop_id'];
    $category = $_POST['category'];
    $brand = $_POST['brand'];
    $type = $_POST['type'];
    $discount = $_POST['discount'] ?? 0.00;
    $skin_type = $_POST['skin_type'] ?? 'none';
    $description = $_POST['description'] ?? '';

    $conn->begin_transaction();
    try {
        $image = uploadFile($_FILES['image'], "Uploads/", "product_");

        $stmt = $conn->prepare("INSERT INTO products (name, price, quantity, stock_type, sold_count, shop_id, image, category, brand, type, discount, skin_type, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sdisisssssdss", $name, $price, $quantity, $stock_type, $sold_count, $shop_id, $image, $category, $brand, $type, $discount, $skin_type, $description);
            if ($stmt->execute()) {
                $product_id = $conn->insert_id;

                if (isset($_FILES['extra_photos'])) {
                    $extra_photos = $_FILES['extra_photos'];
                    $photo_stmt = $conn->prepare("INSERT INTO product_photos (product_id, photo_url) VALUES (?, ?)");
                    for ($i = 0; $i < count($extra_photos['name']); $i++) {
                        if ($extra_photos['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                        $file = [
                            'name' => $extra_photos['name'][$i],
                            'type' => $extra_photos['type'][$i],
                            'tmp_name' => $extra_photos['tmp_name'][$i],
                            'error' => $extra_photos['error'][$i],
                            'size' => $extra_photos['size'][$i]
                        ];
                        $photo_path = uploadFile($file, "Uploads/", "product_extra_");
                        if ($photo_path) {
                            $photo_stmt->bind_param("is", $product_id, $photo_path);
                            $photo_stmt->execute();
                        }
                    }
                    $photo_stmt->close();
                }

                $shop_stmt = $conn->prepare("SELECT name FROM shops WHERE id = ?");
                $shop_stmt->bind_param("i", $shop_id);
                $shop_stmt->execute();
                $shop_result = $shop_stmt->get_result();
                $shop = $shop_result->fetch_assoc();
                $shop_name = $shop['name'];
                $shop_stmt->close();

                $notification_message = "New product '$name' added at $shop_name! Check it out and buy now!";
                $user_stmt = $conn->query("SELECT id FROM users WHERE role = 'user'");
                $notification_stmt = $conn->prepare("INSERT INTO notifications (user_id, product_id, type, message, created_at) VALUES (?, ?, 'product_added', ?, NOW())");
                while ($user = $user_stmt->fetch_assoc()) {
                    $notification_stmt->bind_param("iis", $user['id'], $product_id, $notification_message);
                    $notification_stmt->execute();
                }
                $notification_stmt->close();
                $user_stmt->free();

                $conn->commit();
                $_SESSION['success_message'] = "Product added successfully!";
            } else {
                throw new Exception("Failed to add product: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}

// Update Product
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_product'])) {
    $id = $_POST['product_id'];
    $name = $_POST['product_name'];
    $price = $_POST['price'];
    $quantity = $_POST['quantity'] ?? 0;
    $stock_type = $_POST['stock_type'] ?? 'in_stock';
    $sold_count = $_POST['sold_count'] ?? 0;
    $shop_id = $_POST['shop_id'];
    $category = $_POST['category'];
    $brand = $_POST['brand'];
    $type = $_POST['type'];
    $discount = $_POST['discount'] ?? 0.00;
    $skin_type = $_POST['skin_type'] ?? 'none';
    $description = $_POST['description'] ?? '';

    $conn->begin_transaction();
    try {
        $image = isset($_POST['existing_image']) ? $_POST['existing_image'] : NULL;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $image = uploadFile($_FILES['image'], "Uploads/", "product_");
        }

        $stmt = $conn->prepare("UPDATE products SET name = ?, price = ?, quantity = ?, stock_type = ?, sold_count = ?, shop_id = ?, image = ?, category = ?, brand = ?, type = ?, discount = ?, skin_type = ?, description = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("sdisisssssdssi", $name, $price, $quantity, $stock_type, $sold_count, $shop_id, $image, $category, $brand, $type, $discount, $skin_type, $description, $id);
            if ($stmt->execute()) {
                $delete_stmt = $conn->prepare("DELETE FROM product_photos WHERE product_id = ?");
                $delete_stmt->bind_param("i", $id);
                $delete_stmt->execute();
                $delete_stmt->close();

                if (isset($_FILES['extra_photos'])) {
                    $extra_photos = $_FILES['extra_photos'];
                    $photo_stmt = $conn->prepare("INSERT INTO product_photos (product_id, photo_url) VALUES (?, ?)");
                    for ($i = 0; $i < count($extra_photos['name']); $i++) {
                        if ($extra_photos['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                        $file = [
                            'name' => $extra_photos['name'][$i],
                            'type' => $extra_photos['type'][$i],
                            'tmp_name' => $extra_photos['tmp_name'][$i],
                            'error' => $extra_photos['error'][$i],
                            'size' => $extra_photos['size'][$i]
                        ];
                        $photo_path = uploadFile($file, "Uploads/", "product_extra_");
                        if ($photo_path) {
                            $photo_stmt->bind_param("is", $id, $photo_path);
                            $photo_stmt->execute();
                        }
                    }
                    $photo_stmt->close();
                }

                $conn->commit();
                $_SESSION['success_message'] = "Product updated successfully!";
            } else {
                throw new Exception("Failed to update product: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}

// Delete Product
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_product'])) {
    $id = $_POST['product_id'];

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $conn->commit();
                $_SESSION['success_message'] = "Product deleted successfully!";
            } else {
                throw new Exception("Failed to delete product: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Database error: " . $conn->error);
        }
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = $e->getMessage();
    }
    header("Location: manage_shops_products.php" . ($shop_search ? "?shop_search=" . urlencode($shop_search) : "") . ($product_search ? "?product_search=" . urlencode($product_search) : ""));
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Shops & Products - GlamGo</title>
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
            background: linear-gradient(to right, #16a34a, #22c55e); /* Green gradient */
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .update-button:hover {
            background: linear-gradient(to right, #15803d, #16a34a); /* Darker green gradient on hover */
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
        .form-input, .form-select, .form-textarea, .form-file {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus, .form-file:focus {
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
        .extra-photo-field {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }
        .extra-photo-field input {
            flex: 1;
        }
        .remove-photo-btn {
            background-color: #dc2626;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 0.25rem;
            transition: background-color 0.3s ease;
        }
        .remove-photo-btn:hover {
            background-color: #b91c1c;
        }
        .add-photo-button {
            background: linear-gradient(to right, #2563eb, #3b82f6);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .add-photo-button:hover {
            background: linear-gradient(to right, #1d4ed8, #2563eb);
            transform: translateY(-2px);
        }
        .table-image {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 4px;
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
    </style>
    <script>
        function openModal(modalId) {
            document.getElementById(modalId).style.display = "block";
        }
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = "none";
        }
        function addPhotoField(containerId) {
            const container = document.getElementById(containerId);
            const div = document.createElement('div');
            div.className = 'extra-photo-field';
            div.innerHTML = `
                <input type="file" name="extra_photos[]" class="form-file" accept="image/jpeg,image/png">
                <button type="button" class="remove-photo-btn" onclick="this.parentElement.remove()">Remove</button>
            `;
            container.appendChild(div);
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
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Shops & Products</h2>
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
            <!-- Add Shop -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Shop</h3>
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="mb-4">
                        <label for="shop_name" class="form-label">Shop Name</label>
                        <input type="text" name="shop_name" class="form-input" required>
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
                    <div class="mb-4">
                        <label for="phone" class="form-label">Phone Number (Optional)</label>
                        <input type="text" name="phone" class="form-input" pattern="[\+]?[0-9\s\-]{7,15}" title="Enter a valid phone number (7-15 digits, may include +, spaces, or dashes)">
                    </div>
                    <div class="mb-4">
                        <label for="photo" class="form-label">Shop Photo (Optional, JPEG/PNG, Max 5MB)</label>
                        <input type="file" name="photo" class="form-file" accept="image/jpeg,image/png">
                    </div>
                    <button type="submit" name="add_shop" class="action-button">Add Shop</button>
                </form>
            </div>

            <!-- Add Product -->
            <div class="bg-white p-8 rounded-lg card-shadow fade-in">
                <h3 class="text-2xl font-semibold text-gray-800 mb-6">Add New Product</h3>
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="mb-4">
                        <label for="product_name" class="form-label">Product Name</label>
                        <input type="text" name="product_name" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="price" class="form-label">Price (LKR)</label>
                        <input type="number" name="price" class="form-input" required step="0.01">
                    </div>
                    <div class="mb-4">
                        <label for="quantity" class="form-label">Quantity (In Stock)</label>
                        <input type="number" name="quantity" class="form-input" required min="0" value="0">
                    </div>
                    <div class="mb-4">
                        <label for="stock_type" class="form-label">Stock Status</label>
                        <select name="stock_type" class="form-select" required>
                            <option value="in_stock">In Stock</option>
                            <option value="low_stock">Low Stock</option>
                            <option value="out_of_stock">Out of Stock</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="sold_count" class="form-label">Quantity Sold</label>
                        <input type="number" name="sold_count" class="form-input" required min="0" value="0">
                    </div>
                    <div class="mb-4">
                        <label for="shop_id" class="form-label">Shop</label>
                        <select name="shop_id" class="form-select" required>
                            <?php
                            $shops = $conn->query("SELECT * FROM shops");
                            if ($shops) {
                                while ($shop = $shops->fetch_assoc()) {
                                    echo "<option value='{$shop['id']}'>" . htmlspecialchars($shop['name']) . " (" . htmlspecialchars($shop['district']) . ")</option>";
                                }
                                $shops->free();
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="image" class="form-label">Primary Product Image (JPEG/PNG, Max 5MB)</label>
                        <input type="file" name="image" class="form-file" accept="image/jpeg,image/png" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Additional Product Photos (Optional, JPEG/PNG, Max 5MB each)</label>
                        <div id="extraPhotosAdd">
                            <div class="extra-photo-field">
                                <input type="file" name="extra_photos[]" class="form-file" accept="image/jpeg,image/png">
                                <button type="button" class="remove-photo-btn" onclick="this.parentElement.remove()">Remove</button>
                            </div>
                        </div>
                        <button type="button" class="add-photo-button mt-2" onclick="addPhotoField('extraPhotosAdd')">Add Another Photo</button>
                    </div>
                    <div class="mb-4">
                        <label for="description" class="form-label">Product Description</label>
                        <textarea name="description" class="form-textarea" rows="4" placeholder="Enter product description"></textarea>
                    </div>
                    <div class="mb-4">
                        <label for="category" class="form-label">Category</label>
                        <select name="category" class="form-select" required>
                            <option value="all">All</option>
                            <option value="men">Men</option>
                            <option value="women">Women</option>
                            <option value="children">Children</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="brand" class="form-label">Brand</label>
                        <input type="text" name="brand" class="form-input" required>
                    </div>
                    <div class="mb-4">
                        <label for="type" class="form-label">Type</label>
                        <select name="type" class="form-select" required>
                            <option value="other">Other</option>
                            <option value="natural_products">Natural Products</option>
                            <option value="grooming_tools">Grooming Tools</option>
                            <option value="gift_items">Gift Items</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="skin_type" class="form-label">Skin Type</label>
                        <select name="skin_type" class="form-select" required>
                            <option value="none">None</option>
                            <option value="combination">Combination</option>
                            <option value="sensitive">Sensitive</option>
                            <option value="dry">Dry</option>
                            <option value="normal">Normal</option>
                            <option value="oily">Oily</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="discount" class="form-label">Discount (%)</label>
                        <input type="number" name="discount" class="form-input" min="0" max="100" step="0.01" value="0.00">
                    </div>
                    <button type="submit" name="add_product" class="action-button">Add Product</button>
                </form>
            </div>
        </div>

        <!-- Search Shops -->
        <div class="table-container fade-in mb-6">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Shops</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="shop_search" class="form-input" value="<?php echo htmlspecialchars($shop_search); ?>" placeholder="Search by shop name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Shops</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Name</th>
                            <th>Address</th>
                            <th>District</th>
                            <th>Phone</th>
                            <th>Photo</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $shops_query = "SELECT * FROM shops";
                        if (!empty($shop_search)) {
                            $shops_query .= " WHERE name LIKE ?";
                            $stmt = $conn->prepare($shops_query);
                            $search_term = "%" . $shop_search . "%";
                            $stmt->bind_param("s", $search_term);
                        } else {
                            $stmt = $conn->prepare($shops_query);
                        }
                        $stmt->execute();
                        $shops = $stmt->get_result();
                        if ($shops) {
                            while ($shop = $shops->fetch_assoc()) {
                                echo "<tr class='table-row-hover'>";
                                echo "<td>" . htmlspecialchars($shop['name']) . "</td>";
                                echo "<td>" . htmlspecialchars($shop['address']) . "</td>";
                                echo "<td>" . htmlspecialchars($shop['district']) . "</td>";
                                echo "<td>" . (isset($shop['phone']) ? htmlspecialchars($shop['phone']) : 'N/A') . "</td>";
                                echo "<td>" . (isset($shop['photo']) && $shop['photo'] ? "<img src='" . htmlspecialchars($shop['photo']) . "' alt='" . htmlspecialchars($shop['name']) . "' class='table-image'>" : "No Photo") . "</td>";
                                echo "<td>";
                                echo "<form method='POST' action='' class='inline'>
                                        <input type='hidden' name='shop_id' value='{$shop['id']}'>
                                        <button type='submit' name='delete_shop' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this shop?\")'>Delete</button>
                                      </form>";
                                echo "<button onclick='openModal(\"update-shop-modal-{$shop['id']}\")' class='update-button ml-2'>Update</button>";
                                echo "</td>";
                                echo "</tr>";
                            }
                            $shops->free();
                        }
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Search Products -->
        <div class="table-container fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-4">Search Products</h3>
            <form method="GET" action="" class="mb-4 flex gap-2">
                <input type="text" name="product_search" class="form-input" value="<?php echo htmlspecialchars($product_search); ?>" placeholder="Search by product name...">
                <button type="submit" class="search-button">Search</button>
            </form>
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Manage Products</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-y-2">
                    <thead>
                        <tr class="table-header">
                            <th>Name</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Stock Status</th>
                            <th>Quantity Sold</th>
                            <th>Shop</th>
                            <th>Image</th>
                            <th>Category</th>
                            <th>Brand</th>
                            <th>Type</th>
                            <th>Skin Type</th>
                            <th>Discount (%)</th>
                            <th>Description</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody class="table-body">
                        <?php
                        $products_query = "SELECT p.*, s.name as shop_name, s.district FROM products p JOIN shops s ON p.shop_id = s.id";
                        if (!empty($product_search)) {
                            $products_query .= " WHERE p.name LIKE ?";
                            $stmt = $conn->prepare($products_query);
                            $search_term = "%" . $product_search . "%";
                            $stmt->bind_param("s", $search_term);
                        } else {
                            $stmt = $conn->prepare($products_query);
                        }
                        $stmt->execute();
                        $products = $stmt->get_result();
                        if ($products) {
                            while ($product = $products->fetch_assoc()) {
                                $photo_stmt = $conn->prepare("SELECT photo_url FROM product_photos WHERE product_id = ?");
                                $photo_stmt->bind_param("i", $product['id']);
                                $photo_stmt->execute();
                                $extra_photos = $photo_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                                $photo_stmt->close();

                                echo "<tr class='table-row-hover'>";
                                echo "<td>" . htmlspecialchars($product['name']) . "</td>";
                                echo "<td>LKR " . htmlspecialchars($product['price']) . "</td>";
                                echo "<td>" . htmlspecialchars($product['quantity']) . "</td>";
                                echo "<td>" . ucfirst(str_replace('_', ' ', $product['stock_type'])) . "</td>";
                                echo "<td>" . htmlspecialchars($product['sold_count']) . "</td>";
                                echo "<td>" . htmlspecialchars($product['shop_name']) . " (" . htmlspecialchars($product['district']) . ")</td>";
                                echo "<td><img src='" . htmlspecialchars($product['image']) . "' alt='" . htmlspecialchars($product['name']) . "' class='table-image'></td>";
                                echo "<td>" . htmlspecialchars($product['category']) . "</td>";
                                echo "<td>" . htmlspecialchars($product['brand']) . "</td>";
                                echo "<td>" . htmlspecialchars($product['type']) . "</td>";
                                echo "<td>" . htmlspecialchars($product['skin_type']) . "</td>";
                                echo "<td>" . ($product['discount'] > 0 ? htmlspecialchars($product['discount']) : '0.00') . "</td>";
                                echo "<td>" . htmlspecialchars($product['description']) . "</td>";
                                echo "<td>";
                                echo "<form method='POST' action='' class='inline'>
                                        <input type='hidden' name='product_id' value='{$product['id']}'>
                                        <button type='submit' name='delete_product' class='delete-button' onclick='return confirm(\"Are you sure you want to delete this product?\")'>Delete</button>
                                      </form>";
                                echo "<button onclick='openModal(\"update-product-modal-{$product['id']}\")' class='update-button ml-2'>Update</button>";
                                echo "</td>";
                                echo "</tr>";
                            }
                            $products->free();
                        }
                        $stmt->close();
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Shop Update Modals -->
        <?php
        $stmt = $conn->prepare("SELECT * FROM shops");
        $stmt->execute();
        $shops = $stmt->get_result();
        if ($shops) {
            while ($shop = $shops->fetch_assoc()) {
                ?>
                <div id="update-shop-modal-<?php echo $shop['id']; ?>" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('update-shop-modal-<?php echo $shop['id']; ?>')">×</span>
                        <h3 class="text-2xl font-semibold text-gray-800 mb-6">Update Shop</h3>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <input type="hidden" name="shop_id" value="<?php echo $shop['id']; ?>">
                            <input type="hidden" name="existing_photo" value="<?php echo isset($shop['photo']) ? htmlspecialchars($shop['photo']) : ''; ?>">
                            <div class="mb-4">
                                <label for="shop_name" class="form-label">Shop Name</label>
                                <input type="text" name="shop_name" value="<?php echo htmlspecialchars($shop['name']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="address" class="form-label">Address</label>
                                <input type="text" name="address" value="<?php echo htmlspecialchars($shop['address']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="district" class="form-label">District</label>
                                <select name="district" class="form-select" required>
                                    <?php
                                    foreach ($districts as $district) {
                                        $selected = $district == $shop['district'] ? 'selected' : '';
                                        echo "<option value='$district' $selected>" . htmlspecialchars($district) . "</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="phone" class="form-label">Phone Number (Optional)</label>
                                <input type="text" name="phone" value="<?php echo isset($shop['phone']) ? htmlspecialchars($shop['phone']) : ''; ?>" class="form-input" pattern="[\+]?[0-9\s\-]{7,15}" title="Enter a valid phone number (7-15 digits, may include +, spaces, or dashes)">
                            </div>
                            <div class="mb-4">
                                <label for="photo" class="form-label">Shop Photo (Optional, JPEG/PNG, Max 5MB)</label>
                                <input type="file" name="photo" class="form-file" accept="image/jpeg,image/png">
                                <?php if (isset($shop['photo']) && $shop['photo']) { ?>
                                    <p class="text-sm text-gray-600 mt-1">Current: <img src="<?php echo htmlspecialchars($shop['photo']); ?>" alt="Current photo" class="table-image mt-1"></p>
                                <?php } ?>
                            </div>
                            <button type="submit" name="update_shop" class="action-button">Update Shop</button>
                        </form>
                    </div>
                </div>
                <?php
            }
            $shops->free();
        }
        $stmt->close();
        ?>

        <!-- Product Update Modals -->
        <?php
        $stmt = $conn->prepare("SELECT p.*, s.name as shop_name, s.district FROM products p JOIN shops s ON p.shop_id = s.id");
        $stmt->execute();
        $products = $stmt->get_result();
        if ($products) {
            while ($product = $products->fetch_assoc()) {
                $photo_stmt = $conn->prepare("SELECT photo_url FROM product_photos WHERE product_id = ?");
                $photo_stmt->bind_param("i", $product['id']);
                $photo_stmt->execute();
                $extra_photos = $photo_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $photo_stmt->close();
                ?>
                <div id="update-product-modal-<?php echo $product['id']; ?>" class="modal">
                    <div class="modal-content">
                        <span class="close" onclick="closeModal('update-product-modal-<?php echo $product['id']; ?>')">×</span>
                        <h3 class="text-2xl font-semibold text-gray-800 mb-6">Update Product</h3>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                            <input type="hidden" name="existing_image" value="<?php echo htmlspecialchars($product['image']); ?>">
                            <div class="mb-4">
                                <label for="product_name" class="form-label">Product Name</label>
                                <input type="text" name="product_name" value="<?php echo htmlspecialchars($product['name']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="price" class="form-label">Price (LKR)</label>
                                <input type="number" name="price" value="<?php echo $product['price']; ?>" class="form-input" required step="0.01">
                            </div>
                            <div class="mb-4">
                                <label for="quantity" class="form-label">Quantity (In Stock)</label>
                                <input type="number" name="quantity" value="<?php echo $product['quantity']; ?>" class="form-input" required min="0">
                            </div>
                            <div class="mb-4">
                                <label for="stock_type" class="form-label">Stock Status</label>
                                <select name="stock_type" class="form-select" required>
                                    <option value="in_stock" <?php echo $product['stock_type'] == 'in_stock' ? 'selected' : ''; ?>>In Stock</option>
                                    <option value="low_stock" <?php echo $product['stock_type'] == 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                                    <option value="out_of_stock" <?php echo $product['stock_type'] == 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="sold_count" class="form-label">Quantity Sold</label>
                                <input type="number" name="sold_count" value="<?php echo $product['sold_count']; ?>" class="form-input" required min="0">
                            </div>
                            <div class="mb-4">
                                <label for="shop_id" class="form-label">Shop</label>
                                <select name="shop_id" class="form-select" required>
                                    <?php
                                    $shops = $conn->query("SELECT * FROM shops");
                                    if ($shops) {
                                        while ($shop = $shops->fetch_assoc()) {
                                            $selected = $shop['id'] == $product['shop_id'] ? 'selected' : '';
                                            echo "<option value='{$shop['id']}' $selected>" . htmlspecialchars($shop['name']) . " (" . htmlspecialchars($shop['district']) . ")</option>";
                                        }
                                        $shops->free();
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="image" class="form-label">Primary Product Image (JPEG/PNG, Max 5MB)</label>
                                <input type="file" name="image" class="form-file" accept="image/jpeg,image/png">
                                <p class="text-sm text-gray-600 mt-1">Current: <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="Current image" class="table-image mt-1"></p>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Additional Product Photos (Optional, JPEG/PNG, Max 5MB each)</label>
                                <div id="extraPhotosUpdate<?php echo $product['id']; ?>">
                                    <?php
                                    foreach ($extra_photos as $photo) {
                                        echo "<div class='extra-photo-field'>
                                                <input type='text' name='existing_extra_photos[]' value='" . htmlspecialchars($photo['photo_url']) . "' class='form-input' readonly>
                                                <button type='button' class='remove-photo-btn' onclick='this.parentElement.remove()'>Remove</button>
                                                <p class='text-sm text-gray-600 mt-1'><img src='" . htmlspecialchars($photo['photo_url']) . "' alt='Extra photo' class='table-image mt-1'></p>
                                              </div>";
                                    }
                                    ?>
                                    <div class="extra-photo-field">
                                        <input type="file" name="extra_photos[]" class="form-file" accept="image/jpeg,image/png">
                                        <button type="button" class="remove-photo-btn" onclick="this.parentElement.remove()">Remove</button>
                                    </div>
                                </div>
                                <button type="button" class="add-photo-button mt-2" onclick="addPhotoField('extraPhotosUpdate<?php echo $product['id']; ?>')">Add Another Photo</button>
                            </div>
                            <div class="mb-4">
                                <label for="description" class="form-label">Product Description</label>
                                <textarea name="description" class="form-textarea" rows="4" placeholder="Enter product description"><?php echo htmlspecialchars($product['description']); ?></textarea>
                            </div>
                            <div class="mb-4">
                                <label for="category" class="form-label">Category</label>
                                <select name="category" class="form-select" required>
                                    <option value="all" <?php echo $product['category'] == 'all' ? 'selected' : ''; ?>>All</option>
                                    <option value="men" <?php echo $product['category'] == 'men' ? 'selected' : ''; ?>>Men</option>
                                    <option value="women" <?php echo $product['category'] == 'women' ? 'selected' : ''; ?>>Women</option>
                                    <option value="children" <?php echo $product['category'] == 'children' ? 'selected' : ''; ?>>Children</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="brand" class="form-label">Brand</label>
                                <input type="text" name="brand" value="<?php echo htmlspecialchars($product['brand']); ?>" class="form-input" required>
                            </div>
                            <div class="mb-4">
                                <label for="type" class="form-label">Type</label>
                                <select name="type" class="form-select" required>
                                    <option value="other" <?php echo $product['type'] == 'other' ? 'selected' : ''; ?>>Other</option>
                                    <option value="natural_products" <?php echo $product['type'] == 'natural_products' ? 'selected' : ''; ?>>Natural Products</option>
                                    <option value="grooming_tools" <?php echo $product['type'] == 'grooming_tools' ? 'selected' : ''; ?>>Grooming Tools</option>
                                    <option value="gift_items" <?php echo $product['type'] == 'gift_items' ? 'selected' : ''; ?>>Gift Items</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="skin_type" class="form-label">Skin Type</label>
                                <select name="skin_type" class="form-select" required>
                                    <option value="none" <?php echo $product['skin_type'] == 'none' ? 'selected' : ''; ?>>None</option>
                                    <option value="combination" <?php echo $product['skin_type'] == 'combination' ? 'selected' : ''; ?>>Combination</option>
                                    <option value="sensitive" <?php echo $product['skin_type'] == 'sensitive' ? 'selected' : ''; ?>>Sensitive</option>
                                    <option value="dry" <?php echo $product['skin_type'] == 'dry' ? 'selected' : ''; ?>>Dry</option>
                                    <option value="normal" <?php echo $product['skin_type'] == 'normal' ? 'selected' : ''; ?>>Normal</option>
                                    <option value="oily" <?php echo $product['skin_type'] == 'oily' ? 'selected' : ''; ?>>Oily</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label for="discount" class="form-label">Discount (%)</label>
                                <input type="number" name="discount" value="<?php echo $product['discount']; ?>" class="form-input" min="0" max="100" step="0.01">
                            </div>
                            <button type="submit" name="update_product" class="action-button">Update Product</button>
                        </form>
                    </div>
                </div>
                <?php
            }
            $products->free();
        }
        $stmt->close();
        ?>
    </section>
</body>
</html>
<?php
$conn->close();
?>