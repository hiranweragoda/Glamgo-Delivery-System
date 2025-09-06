<?php
header('Content-Type: application/json');
include 'db_connect.php';

if (!isset($_GET['user_id'])) {
    error_log("Missing user_id in fetch_pending_admins.php");
    echo json_encode(['status' => 'error', 'message' => 'Missing user_id']);
    exit();
}

$user_id = (int)$_GET['user_id'];

// Verify user exists
$stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
if ($stmt === false) {
    error_log("Failed to prepare user check: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: Failed to prepare user check']);
    exit();
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
if ($stmt->get_result()->num_rows === 0) {
    error_log("Invalid user_id: $user_id");
    echo json_encode(['status' => 'error', 'message' => 'Invalid user_id']);
    $stmt->close();
    exit();
}
$stmt->close();

// Fetch admins and their pending message counts
$stmt = $conn->prepare("
    SELECT a.id, a.name, COUNT(cm.id) as message_count
    FROM admins a
    LEFT JOIN chat_messages cm ON a.id = cm.sender_id AND cm.receiver_id = ? AND cm.seen = FALSE
    WHERE a.role = 'admin'
    GROUP BY a.id, a.name
");
if ($stmt === false) {
    error_log("Failed to prepare pending admins query: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: Failed to prepare query']);
    exit();
}
$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) {
    error_log("Failed to fetch pending admins: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    $stmt->close();
    exit();
}
$result = $stmt->get_result();
$admins = [];
$pending_admins = [];
while ($row = $result->fetch_assoc()) {
    $admins[] = [
        'id' => $row['id'],
        'name' => $row['name'],
        'message_count' => (int)$row['message_count']
    ];
    if ($row['message_count'] > 0) {
        $pending_admins[$row['id']] = $row['message_count'];
    }
}
$stmt->close();

echo json_encode(['status' => 'success', 'admins' => $admins, 'pending_admins' => $pending_admins]);
$conn->close();
?>