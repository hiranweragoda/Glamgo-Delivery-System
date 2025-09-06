<?php
session_start();
include 'db_connect.php';

// Validate session and role
if (!isset($_SESSION['role']) || !isset($_POST['order_id']) || !isset($_POST['status']) || $_SESSION['role'] !== 'deliveryman') {
    header("Location: login.php");
    exit();
}

// Sanitize inputs
$order_id = filter_var($_POST['order_id'], FILTER_SANITIZE_NUMBER_INT);
$status = filter_var($_POST['status'], FILTER_SANITIZE_STRING);
$user_id = $_SESSION['user_id'];

// Validate status values
$valid_statuses = ['order_ready_to_delivery', 'on_the_way', 'complete'];
if (!in_array($status, $valid_statuses)) {
    $_SESSION['error'] = "Invalid status value.";
    header("Location: deliverymen_home.php");
    exit();
}

// Start a transaction to ensure atomicity
$conn->begin_transaction();

try {
    // Check current status and existence of the order to prevent invalid updates
    $stmt_check = $conn->prepare("SELECT status FROM orders WHERE id = ?");
    $stmt_check->bind_param("i", $order_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $order_data = $result_check->fetch_assoc();
    $stmt_check->close();

    if (!$order_data) {
        throw new Exception("Order not found.");
    }
    $current_status = $order_data['status'];

    // If the deliveryman is picking up an order from the warehouse for the first time
    if ($current_status === 'order_in_your_district_warehouse' && $status === 'order_ready_to_delivery') {
        // Step 1: Insert into order_deliveryman_log to officially assign this order
        $log_assign_sql = "INSERT INTO order_deliveryman_log (order_id, deliveryman_id, assigned_at) VALUES (?, ?, NOW())";
        $log_assign_stmt = $conn->prepare($log_assign_sql);
        $log_assign_stmt->bind_param("ii", $order_id, $user_id);
        $log_assign_stmt->execute();
        $log_assign_stmt->close();
        
        // Step 2: Remove the order from the warehouse log
        $delete_sql = "DELETE FROM order_warehouse_log WHERE order_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("i", $order_id);
        $delete_stmt->execute();
        $delete_stmt->close();

        // Step 3: Update the order's status
        $update_sql = "UPDATE orders SET status = ? WHERE id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("si", $status, $order_id);
        $update_stmt->execute();
        $update_stmt->close();

        $_SESSION['success'] = "Order successfully assigned and marked as 'Ready for Delivery'.";
    } elseif ($current_status !== 'order_in_your_district_warehouse' && in_array($status, $valid_statuses)) {
        // This handles subsequent status changes for an already assigned order
        $update_sql = "UPDATE orders SET status = ? WHERE id = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("si", $status, $order_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        // Log the status change
        $log_status_sql = "INSERT INTO order_status_log (order_id, deliveryman_id, status, changed_at) VALUES (?, ?, ?, NOW())";
        $log_status_stmt = $conn->prepare($log_status_sql);
        $log_status_stmt->bind_param("iis", $order_id, $user_id, $status);
        $log_status_stmt->execute();
        $log_status_stmt->close();

        $_SESSION['success'] = "Order status updated to '$status' successfully.";
    } else {
        // Invalid state transition
        throw new Exception("Invalid order status update. Current status is '{$current_status}'.");
    }

    // Commit the transaction
    $conn->commit();
} catch (Exception $e) {
    // Rollback the transaction on error
    $conn->rollback();
    $_SESSION['error'] = "Error updating order status: " . $e->getMessage();
}

$conn->close();

// Redirect back to the deliveryman dashboard
header("Location: deliverymen_home.php");
exit();
?>