<?php
header('Content-Type: application/json');
include 'db_connect.php';

if (isset($_GET['product_id'])) {
    $product_id = $_GET['product_id'];
    $stmt = $conn->prepare("SELECT photo_url FROM product_photos WHERE product_id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $photos = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    echo json_encode($photos);
} else {
    echo json_encode([]);
}
$conn->close();
?>