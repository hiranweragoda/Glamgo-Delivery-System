<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $order_id = $_POST['order_id'];
    $name = $_POST['name'];
    $feedback_text = $_POST['feedback'];
    $rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
    $photo = '';

    // Validate rating
    if ($rating < 1 || $rating > 5) {
        $_SESSION['error_message'] = "Invalid rating value.";
        header("Location: feedback.php");
        exit();
    }

    // Verify that the order belongs to the user and is complete
    $stmt = $conn->prepare("SELECT id FROM orders WHERE id = ? AND user_id = ? AND status = 'complete'");
    $stmt->bind_param("ii", $order_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows == 0) {
        $_SESSION['error_message'] = "Invalid order or order not completed.";
        header("Location: feedback.php");
        exit();
    }
    $stmt->close();

    // Check if feedback already exists for this order
    $stmt = $conn->prepare("SELECT id FROM feedback WHERE order_id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $_SESSION['error_message'] = "Feedback already submitted for this order.";
        header("Location: feedback.php");
        exit();
    }
    $stmt->close();

    // Handle photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $photo = 'uploads/' . uniqid() . '_' . basename($_FILES['photo']['name']);
        move_uploaded_file($_FILES['photo']['tmp_name'], $photo);
    }

    // Insert feedback into database
    $stmt = $conn->prepare("INSERT INTO feedback (order_id, user_id, name, feedback, rating, photo) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iissss", $order_id, $user_id, $name, $feedback_text, $rating, $photo);
    $stmt->execute();
    $stmt->close();

    $_SESSION['success_message'] = "Feedback submitted successfully.";
    header("Location: feedback.php");
    exit();
} else {
    $_SESSION['error_message'] = "Invalid request.";
    header("Location: feedback.php");
    exit();
}
?>