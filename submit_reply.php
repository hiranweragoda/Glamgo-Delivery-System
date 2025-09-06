<?php
session_start();
include 'db_connect.php';

$response = ['success' => false, 'error' => ''];

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    $response['error'] = 'You must be logged in as an admin to post a reply.';
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $comment = trim(filter_input(INPUT_POST, 'comment', FILTER_SANITIZE_STRING));
    $parent_comment_id = filter_input(INPUT_POST, 'parent_comment_id', FILTER_VALIDATE_INT);
    $photo = $_FILES['photo'] ?? null;

    if (!$product_id || empty($comment)) {
        $response['error'] = 'Product ID and comment are required.';
        echo json_encode($response);
        exit();
    }

    $admin_id = (int)$_SESSION['user_id']; // Assuming user_id is used for admin ID in session
    $photo_path = null;

    // Validate product_id
    $stmt_check_product = $conn->prepare("SELECT 1 FROM products WHERE id = ? LIMIT 1");
    if ($stmt_check_product === false) {
        $response['error'] = 'Database prepare failed (product check): ' . $conn->error;
        echo json_encode($response);
        exit();
    }
    $stmt_check_product->bind_param("i", $product_id);
    $stmt_check_product->execute();
    if ($stmt_check_product->get_result()->num_rows === 0) {
        $response['error'] = 'Invalid product ID.';
        echo json_encode($response);
        exit();
    }
    $stmt_check_product->close();

    // Handle photo upload
    if ($photo && $photo['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/';
        if (!file_exists($upload_dir)) {
            if (!mkdir($upload_dir, 0777, true)) {
                $response['error'] = 'Failed to create uploads directory: ' . error_get_last()['message'];
                echo json_encode($response);
                exit();
            }
        }

        $file_name = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', basename($photo['name']));
        $target_file = $upload_dir . $file_name;
        $image_file_type = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];

        if (!in_array($image_file_type, $allowed_types)) {
            $response['error'] = 'Only JPG, JPEG, PNG, and GIF files are allowed.';
            echo json_encode($response);
            exit();
        }

        if ($photo['size'] > 2 * 1024 * 1024) {
            $response['error'] = 'File size must be less than 2MB.';
            echo json_encode($response);
            exit();
        }

        if (!getimagesize($photo['tmp_name'])) {
            $response['error'] = 'File is not a valid image.';
            echo json_encode($response);
            exit();
        }

        if (!move_uploaded_file($photo['tmp_name'], $target_file)) {
            $response['error'] = 'Failed to upload photo: ' . error_get_last()['message'];
            echo json_encode($response);
            exit();
        }
        $photo_path = 'uploads/' . $file_name;
    } elseif ($photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
        $response['error'] = 'Photo upload error: ' . $photo['error'];
        echo json_encode($response);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO product_comments (product_id, admin_id, comment, photo, parent_comment_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if ($stmt === false) {
        $response['error'] = 'Database prepare failed: ' . $conn->error;
        echo json_encode($response);
        exit();
    }

    $stmt->bind_param("iissi", $product_id, $admin_id, $comment, $photo_path, $parent_comment_id);

    if ($stmt->execute()) {
        $response['success'] = true;
    } else {
        $response['error'] = 'Failed to post reply: ' . $stmt->error;
        if ($photo_path && file_exists($target_file)) {
            unlink($target_file);
        }
    }

    $stmt->close();
}

echo json_encode($response);
$conn->close();
?>