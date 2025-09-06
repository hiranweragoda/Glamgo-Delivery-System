<?php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated.']);
    exit();
}

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$current_viewer_id = (int)$_SESSION['user_id'];
$current_viewer_role = $_SESSION['role'];

if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid user ID.']);
    exit();
}

$stmt = null;

if ($current_viewer_role == 'user') {
    // User is viewing their chat, mark messages from admin to this user as seen
    $stmt = $conn->prepare("UPDATE chat_messages SET seen = TRUE WHERE receiver_id = ? AND sender_type = 'admin' AND receiver_type = 'user' AND seen = FALSE");
    if ($stmt === false) {
        error_log("Failed to prepare user mark seen statement: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        exit();
    }
    $stmt->bind_param("i", $user_id);
} elseif ($current_viewer_role == 'admin') {
    // Admin is viewing a user's chat, mark messages from this user to admin support as seen
    // Note: This 'seen' field for user-to-admin messages could be improved with a many-to-many seen table
    // if you need to track which *specific* admin has seen it. For now, marking it globally seen for all admins.
    // If a user sends a message to admin_support, and an admin sees it, it's marked as seen.
    $stmt = $conn->prepare("UPDATE chat_messages SET seen = TRUE WHERE sender_id = ? AND sender_type = 'user' AND receiver_type = 'admin' AND seen = FALSE");
    if ($stmt === false) {
        error_log("Failed to prepare admin mark seen statement: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        exit();
    }
    $stmt->bind_param("i", $user_id);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized role.']);
    exit();
}

if (!$stmt->execute()) {
    error_log("Failed to mark messages seen: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to mark messages as seen: ' . $stmt->error]);
} else {
    echo json_encode(['status' => 'success', 'message' => 'Messages marked as seen.']);
}

$stmt->close();
$conn->close();
?>