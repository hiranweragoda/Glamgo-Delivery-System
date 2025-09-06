<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_POST['notification_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$notification_id = $_POST['notification_id'];

$stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $notification_id, $user_id);
$stmt->execute();
$stmt->close();

header("Location: index.php");
exit();
?>