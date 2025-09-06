<?php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated as admin.']);
    exit();
}

$admin_id = (int)$_SESSION['user_id']; // This is the admin who is checking for pending messages

$pending_users = [];

// Count messages from users that are directed to 'admin' receiver_type and are not seen
// The 'seen' status here is a bit tricky. If one admin sees it, it's marked seen for all.
// If you need per-admin seen status, a separate table would be necessary.
$query = "SELECT sender_id, COUNT(*) as message_count
          FROM chat_messages
          WHERE sender_type = 'user' AND receiver_type = 'admin' AND seen = FALSE
          GROUP BY sender_id";

$stmt = $conn->prepare($query);
if ($stmt === false) {
    error_log("Failed to prepare pending users query: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit();
}

if (!$stmt->execute()) {
    error_log("Failed to fetch pending users: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch pending users: ' . $stmt->error]);
    $stmt->close();
    exit();
}

$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending_users[$row['sender_id']] = $row['message_count'];
}
$stmt->close();
$conn->close();

echo json_encode(['status' => 'success', 'pending_users' => $pending_users]);
?>