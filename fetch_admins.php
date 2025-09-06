<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit();
}

$stmt = $conn->prepare("SELECT id, name FROM admins WHERE role = 'admin'");
if ($stmt === false) {
    echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
    exit();
}
if ($stmt->execute()) {
    $result = $stmt->get_result();
    $admins = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'data' => $admins]);
} else {
    echo json_encode(['success' => false, 'error' => 'Execute failed: ' . $stmt->error]);
}
$stmt->close();
$conn->close();
?>