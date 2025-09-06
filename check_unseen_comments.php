<?php
// check_unseen_comments.php
session_start();
include 'db_connect.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Unauthorized', 'unseen_counts' => []];

// Ensure only admins can access this endpoint
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode($response);
    exit();
}

try {
    $stmt = $conn->prepare("
        SELECT product_id, COUNT(id) AS unseen_count
        FROM product_comments
        WHERE is_seen = 0 AND admin_id IS NULL
        GROUP BY product_id
    ");

    if ($stmt === false) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }

    if (!$stmt->execute()) {
        throw new Exception('Execute failed: ' . $stmt->error);
    }

    $result = $stmt->get_result();
    $unseen_counts = $result->fetch_all(MYSQLI_ASSOC);

    $response['status'] = 'success';
    $response['message'] = 'Unseen comment counts fetched successfully';
    $response['unseen_counts'] = $unseen_counts;

} catch (Exception $e) {
    $response['message'] = 'Failed to fetch unseen counts: ' . $e->getMessage();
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