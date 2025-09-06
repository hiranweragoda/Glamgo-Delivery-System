<?php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$current_viewer_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$current_viewer_role = isset($_SESSION['role']) ? $_SESSION['role'] : '';

if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid user ID.']);
    exit();
}

// Ensure the current viewer is either the user themselves or an admin
if ($current_viewer_role === 'user' && $user_id !== $current_viewer_id) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$messages = [];
$stmt = null;

// Messages from the user to the admin support channel (receiver_type='admin')
// OR messages from any admin to this specific user (receiver_id = user_id AND sender_type = 'admin')
$query = "SELECT id, sender_id, receiver_id, sender_type, message, timestamp, seen
          FROM chat_messages
          WHERE (sender_id = ? AND receiver_type = 'admin' AND sender_type = 'user')
             OR (receiver_id = ? AND sender_type = 'admin' AND receiver_type = 'user')
          ORDER BY timestamp ASC";

$stmt = $conn->prepare($query);

if ($stmt === false) {
    error_log("Failed to prepare statement: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("ii", $user_id, $user_id);

if (!$stmt->execute()) {
    error_log("Failed to fetch messages: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch messages: ' . $stmt->error]);
    $stmt->close();
    exit();
}

$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}
$stmt->close();
$conn->close();

echo json_encode(['status' => 'success', 'messages' => $messages]);
?>