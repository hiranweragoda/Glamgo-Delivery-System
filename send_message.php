<?php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authenticated.']);
    exit();
}

$sender_id = (int)$_POST['sender_id'];
$receiver_id = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : null;
$message = trim($_POST['message']);
$sender_name = $_POST['sender_name'];

if (empty($message)) {
    echo json_encode(['status' => 'error', 'message' => 'Message cannot be empty.']);
    exit();
}

$is_user_sending = ($_SESSION['role'] == 'user');

$actual_receiver_id;
$sender_type;
$receiver_type;

if ($is_user_sending) {
    // If a user is sending, the receiver is always the admin support channel (ID 0)
    $actual_receiver_id = 0; // The special ID for "all admins" support channel
    $sender_type = 'user';
    $receiver_type = 'admin';
} else {
    // If an admin is sending, they must select a specific user.
    if ($receiver_id === null || $receiver_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid recipient for admin message.']);
        exit();
    }
    $actual_receiver_id = $receiver_id; // The specific user ID
    $sender_type = 'admin';
    $receiver_type = 'user';
}

// Prepare and execute the insert statement for the chat message
$stmt = $conn->prepare("INSERT INTO chat_messages (sender_id, receiver_id, message, sender_type, receiver_type) VALUES (?, ?, ?, ?, ?)");
if ($stmt === false) {
    error_log("Failed to prepare chat message statement: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("iisss", $sender_id, $actual_receiver_id, $message, $sender_type, $receiver_type);

if ($stmt->execute()) {
    $chat_message_id = $conn->insert_id; // Get the ID of the newly inserted chat message

    // If an admin sent a message to a user, create a notification for that user
    if ($sender_type === 'admin' && $receiver_type === 'user') {
        $notification_message = "Admin replied to your message: " . (strlen($message) > 50 ? substr($message, 0, 50) . '...' : $message);
        
        $stmt_notify = $conn->prepare("INSERT INTO notifications (user_id, type, message, seen) VALUES (?, ?, ?, FALSE)");
        if ($stmt_notify === false) {
            error_log("Failed to prepare notification statement: " . $conn->error);
            // Don't exit, chat message already sent successfully
        } else {
            $notification_type = 'admin_chat_reply';
            $stmt_notify->bind_param("iss", $actual_receiver_id, $notification_type, $notification_message);
            if (!$stmt_notify->execute()) {
                error_log("Failed to insert chat reply notification: " . $stmt_notify->error);
            }
            $stmt_notify->close();
        }
    }

    echo json_encode(['status' => 'success', 'message' => 'Message sent!']);
} else {
    error_log("Failed to insert message: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to send message: ' . $stmt->error]);
}

$stmt->close();
$conn->close();
?>