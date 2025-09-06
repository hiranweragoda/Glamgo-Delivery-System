<?php
// fetch_comments.php
session_start(); // Start session to check for admin role
include 'db_connect.php';

header('Content-Type: application/json');

$product_id = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$mark_as_seen = filter_input(INPUT_GET, 'mark_as_seen', FILTER_VALIDATE_BOOLEAN); // New parameter
$response = ['status' => 'error', 'message' => 'Invalid or missing product ID', 'data' => []];

if ($product_id === false || $product_id === null) {
    echo json_encode($response);
    exit();
}

try {
    // Select all necessary fields, including is_seen
    $stmt = $conn->prepare("
        SELECT c.id, c.product_id, c.user_id, c.admin_id,
               COALESCE(u.name, a.name) AS commenter_name,
               c.comment, c.created_at, c.parent_comment_id, c.photo, c.is_seen
        FROM product_comments c
        LEFT JOIN users u ON c.user_id = u.id
        LEFT JOIN admins a ON c.admin_id = a.id
        WHERE c.product_id = ?
        ORDER BY c.created_at ASC
    ");

    if ($stmt === false) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }

    $stmt->bind_param("i", $product_id);

    if (!$stmt->execute()) {
        throw new Exception('Execute failed: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    if ($result) {
        $comments = $result->fetch_all(MYSQLI_ASSOC);
        $response['data'] = $comments;
    }

    $response['status'] = 'success';
    $response['message'] = 'Comments fetched successfully';

    // If the admin is viewing the comments for this product, mark them as seen
    // Only mark as seen if the session role is admin and mark_as_seen is true
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin' && $mark_as_seen) {
        $update_stmt = $conn->prepare("UPDATE product_comments SET is_seen = 1 WHERE product_id = ? AND is_seen = 0");
        if ($update_stmt) {
            $update_stmt->bind_param("i", $product_id);
            $update_stmt->execute();
            $update_stmt->close();
        } else {
            // Log this error, but don't prevent comments from being displayed
            error_log('Failed to prepare update statement for marking comments as seen: ' . $conn->error);
        }
    }

} catch (Exception $e) {
    $response['message'] = 'Failed to load comments: ' . $e->getMessage();
} finally {
    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}

echo json_encode($response);
?>