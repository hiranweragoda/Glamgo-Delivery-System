<?php
session_start();
include 'db_connect.php'; // Ensure this file exists and connects to your database

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$activities = [];
$notifications = [];

// Get user_id if logged in
$user_id = $_SESSION['user_id'] ?? null;


// Fetch recent activities (only if user is logged in)
if ($user_id) {
    $sql_activities = "SELECT o.id AS order_id, o.status, o.order_date
                       FROM orders o
                       WHERE o.user_id = ?
                       ORDER BY o.order_date DESC
                       LIMIT 5";
    $stmt = $conn->prepare($sql_activities);
    if ($stmt === false) {
        // In a production environment, you would log this error, not die
        error_log("Prepare failed for activities: " . $conn->error);
        // Fallback or handle gracefully, e.g., $activities = [];
    } else {
        $stmt->bind_param("i", $user_id);
        if (!$stmt->execute()) {
            error_log("Execute failed for activities: " . $stmt->error);
        }
        $result = $stmt->get_result();
        $activities = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}


// Fetch notifications for refunded canceled orders (only if user is logged in)
if ($user_id) {
    $sql_notifications = "SELECT co.order_id, r.amount, r.processed_at
                          FROM canceled_orders co
                          JOIN refunds r ON co.order_id = r.order_id
                          WHERE co.user_id = ? AND co.status = 'refunded'
                          AND NOT EXISTS (
                              SELECT 1 FROM notifications n
                              WHERE n.user_id = co.user_id
                              AND n.order_id = co.order_id
                              AND n.type = 'refund'
                          )
                          ORDER BY r.processed_at DESC
                          LIMIT 5";
    $stmt = $conn->prepare($sql_notifications);
    if ($stmt === false) {
        error_log("Prepare failed for notifications: " . $conn->error);
    } else {
        $stmt->bind_param("i", $user_id);
        if (!$stmt->execute()) {
            error_log("Execute failed for notifications: " . $stmt->error);
        }
        $result = $stmt->get_result();
        $notifications = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Mark notifications as seen
        if (!empty($notifications)) {
            $sql_insert_notification = "INSERT INTO notifications (user_id, order_id, type, message, created_at)
                                         VALUES (?, ?, 'refund', ?, NOW())
                                         ON DUPLICATE KEY UPDATE created_at = NOW()";
            $message_template = "Refund of LKR %s for Order #%d processed on %s";
            foreach ($notifications as $notification) {
                $msg = sprintf($message_template, $notification['amount'], $notification['order_id'], $notification['processed_at']);
                $stmt = $conn->prepare($sql_insert_notification);
                if ($stmt === false) {
                    error_log("Prepare failed for inserting notification: " . $conn->error);
                } else {
                    $stmt->bind_param("iis", $user_id, $notification['order_id'], $msg);
                    if (!$stmt->execute()) {
                        error_log("Execute failed for inserting notification: " . $stmt->error);
                    }
                    $stmt->close();
                }
            }
        }
    }
}


// Fetch feedback for all orders
$sql_feedback = "SELECT f.name, f.feedback, f.rating, f.photo, f.created_at, o.id AS order_id
                 FROM feedback f
                 JOIN orders o ON f.order_id = o.id
                 ORDER BY f.created_at DESC
                 LIMIT 5";
$stmt = $conn->prepare($sql_feedback);
if ($stmt === false) {
    error_log("Prepare failed for feedback: " . $conn->error);
} else {
    if (!$stmt->execute()) {
        error_log("Execute failed for feedback: " . $stmt->error);
    }
    $result_feedback = $stmt->get_result();
    $feedbacks = $result_feedback->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Fetch pending messages for user (only if user is logged in)
$pending_admins = [];
if ($user_id) {
    $pending_messages_query = "SELECT sender_id, COUNT(*) as message_count
                               FROM chat_messages
                               WHERE receiver_id = ? AND seen = FALSE
                               GROUP BY sender_id";
    $stmt = $conn->prepare($pending_messages_query);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        if (!$stmt->execute()) {
             error_log("Execute failed for pending messages query: " . $stmt->error);
        }
        $pending_result = $stmt->get_result();
        while ($row = $pending_result->fetch_assoc()) {
            $pending_admins[$row['sender_id']] = $row['message_count'];
        }
        $stmt->close();
    } else {
        error_log("Error preparing pending messages query: " . $conn->error);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cosmetic Delivery - Home - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://unpkg.com/swiper/swiper-bundle.min.css">
    <style>
/* Base Styles - Keep your existing ones, as they are good for desktop */
.order-tracker {
    display: flex;
    justify-content: space-between;
    position: relative;
    max-width: 500px;
    margin: 20px auto;
    padding-bottom: 20px;
}
.order-tracker::before {
    content: '';
    position: absolute;
    top: 38px; /* Adjusted to align with larger circle size */
    left: 5%;
    right: 5%;
    height: 4px;
    background: linear-gradient(to right, #FFD700, #ec4899); /* Golden to pink gradient */
    z-index: 1;
}
.order-step {
    position: relative;
    z-index: 2;
    width: 80px; /* Increased from 50px */
    height: 80px; /* Increased from 50px */
    background: radial-gradient(circle, #e5e7eb, #f3f4f6); /* Subtle gradient for steps */
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 0.8rem; /* Increased from 0.6rem for readability */
    font-weight: bold;
    font-family: 'Poppins', sans-serif;
    transition: background-color 0.3s ease, transform 0.3s ease, box-shadow 0.3s ease;
}
.order-step.active {
    background: radial-gradient(circle, #ec4899, #db2777); /* Pink gradient for active */
    box-shadow: 0 0 10px rgba(236, 72, 153, 0.6); /* Pink glow */
    transform: scale(1.1); /* Slight scale up */
}
.order-step.completed {
    background: radial-gradient(circle, #10b981, #059669); /* Green gradient for completed */
    box-shadow: 0 0 10px rgba(16, 185, 129, 0.6); /* Green glow */
    transform: scale(1.1); /* Slight scale up */
}
.order-details {
    text-align: center;
    margin-top: 10px;
    font-family: 'Poppins', sans-serif;
    font-size: 0.9rem;
    color: #374151;
    text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); /* Slight elevation */
    padding: 5px;
    border-radius: 4px;
}
.dropdown {
    position: relative;
    display: inline-block;
}
.dropdown-content {
    display: none;
    position: absolute;
    background-color: white;
    min-width: 160px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    border-radius: 0.375rem;
    z-index: 10;
    top: 100%;
    left: 0;
    max-height: 200px;
    overflow-y: auto;
}
/* This is handled by JS for click, but kept for hover behavior */
.dropdown:hover .dropdown-content {
    display: block;
}
.dropdown-item, .notification-item {
    padding: 0.5rem 1rem;
    color: #4b5563;
    cursor: pointer;
}
.dropdown-item:hover, .notification-item:hover {
    background-color: #f9fafb;
}
.activity-item {
    padding: 0.5rem 1rem;
    color: #4b5563;
    cursor: pointer;
}
.activity-item:hover {
    background-color: #f9fafb;
}
.filter-form {
    display: flex;
    gap: 1rem;
    margin-bottom: 1rem;
    justify-content: center;
    padding: 1rem;
    background-color: #f9fafb;
    border-radius: 0.375rem;
}
.filter-form select, .filter-form input {
    padding: 0.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    font-size: 0.875rem;
}
.filter-form button {
    padding: 0.5rem 1rem;
    background-color: #ec4899;
    color: white;
    border: none;
    border-radius: 0.375rem;
    cursor: pointer;
}
.filter-form button:hover {
    background-color: #db2777;
}
.feedback-photo {
    max-width: 100px;
    height: auto;
    border-radius: 0.375rem;
    margin-top: 0.5rem;
}
.star-rating {
    display: inline-flex;
    direction: rtl;
}
.star-rating input {
    display: none;
}
.star-rating label {
    cursor: pointer;
    font-size: 1.5rem;
    color: #d1d5db;
    padding: 0 2px;
}
.star-rating input:checked ~ label,
.star-rating label:hover,
.star-rating label:hover ~ label {
    color: #f59e0b;
}
.star-display {
    color: #f59e0b;
    font-size: 1.2rem;
}
.menu-bar {
    display: flex;
    justify-content: center;
    gap: 1rem;
    margin-bottom: 1rem;
}
.menu-bar a, .menu-bar .dropdown {
    padding: 0.5rem 1rem;
    background-color: #f9fafb;
    border-radius: 0.375rem;
    text-decoration: none;
    color: #4b5563;
}
.menu-bar a:hover, .menu-bar .dropdown:hover {
    background-color: #ec4899;
    color: white;
}
.hidden {
    display: none;
}

/* Skin Type Section */
.skin-type-section {
    text-align: center;
    margin: 20px 0;
}
.skin-type-grid {
    display: flex;
    justify-content: center;
    gap: 24px; /* Reduced from 32px */
    margin-top: 10px;
    flex-wrap: nowrap; /* Single row */
    padding: 0 1rem;
}
.skin-type-card {
    cursor: pointer;
    text-align: center;
    width: 100%;
    max-width: 240px; /* Reduced from 280px */
    transition: transform 0.2s, border 0.2s;
    flex: 0 0 auto; /* Prevent shrinking or growing */
}
.skin-type-card img {
    width: 100%;
    height: 220px; /* Reduced from 250px */
    object-fit: cover;
    border-radius: 8px;
}
.skin-type-card p {
    margin-top: 8px;
    font-size: 1.1rem; /* Reduced from 1.25rem */
    font-weight: 600;
    font-family: 'Poppins', sans-serif;
    color: #ec4899;
    text-transform: capitalize;
    text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1);
    letter-spacing: 0.02em;
}
.skin-type-card:hover {
    opacity: 0.8;
}
.skin-type-card.selected {
    transform: scale(1.05);
}
.skin-type-card.selected img {
    border: 2px solid #FFD700; /* Gold border around the photo */
    box-shadow: 0 0 10px rgba(255, 215, 0, 0.5); /* Gold glow effect around the photo */
}
.skin-type-products {
    display: none;
    margin-top: 20px;
}
.skin-type-products.active {
    display: block;
}
.skin-type-products .grid {
    display: grid;
    grid-template-columns: repeat(1, minmax(0, 1fr));
    gap: 1.5rem;
    padding: 0 1rem;
}

/* Shared Product Item Styles */
.product-item {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    padding: 0.75rem;
    transition: transform 0.2s, box-shadow 0.2s, box-shadow 0.3s ease; /* Added transition for shine */
    max-width: 320px;
    margin: 0 auto;
}
.product-item:hover {
    transform: scale(1.08);
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.2), 0 0 15px rgba(235, 3, 143, 0.7); /* Added blue shine */
}
.product-item img {
    width: 100%;
    height: 180px;
    object-fit: cover;
    border-radius: 10px;
    margin-bottom: 0.5rem;
}
.product-item h3 {
    font-size: 1.3rem;
    font-weight: 600;
    font-family: 'Poppins', sans-serif;
    color: #333;
    margin: 0.5rem 0;
    text-align: center;
}
.product-item .description-text {
    font-size: 0.95rem;
    font-family: 'Poppins', sans-serif;
    color: #4b5563;
    text-align: center;
    margin-bottom: 0.5rem;
}
.product-item .text-gray-600 {
    font-size: 1rem;
    font-family: 'Poppins', sans-serif;
    color: #4b5563;
    text-align: center;
}
.product-item .text-gray-500 {
    font-size: 0.9rem;
    font-family: 'Poppins', sans-serif;
    color: #6b7280;
    text-align: center;
}
.product-item .text-red-600 {
    font-size: 0.9rem;
    font-family: 'Poppins', sans-serif;
    color: #dc2626;
    text-align: center;
}
.product-item .stock-status {
    font-size: 1rem;
    font-family: 'Poppins', sans-serif;
    text-align: center;
}
.product-item .stock-status.low-stock {
    color: #f59e0b;
}
.product-item .stock-status.out-of-stock {
    color: #dc2626;
}
.product-item .sold-count {
    font-size: 0.95rem;
    color: #6b7280;
    font-family: 'Poppins', sans-serif;
    text-align: center;
    margin-top: 0.5rem;
}
.product-item .bg-pink-600 {
    background-color: #ec4899;
    font-family: 'Poppins', sans-serif;
    font-size: 0.95rem;
    text-align: center;
    padding: 0.5rem 1rem;
    transition: background-color 0.2s;
    display: block;
}
.product-item .bg-pink-600:hover {
    background-color: #db2777;
}
.product-item .buy-now-button {
    color: #fff;
    background-color: #10b981;
    font-family: 'Poppins', sans-serif;
    font-size: 0.95rem;
    text-align: center;
    text-decoration: none;
    padding: 0.5rem 1rem;
    display: block;
    border-radius: 6px;
    transition: background-color 0.2s;
}
.product-item .buy-now-button:hover {
    background-color: #10b981;
}

/* Product Grid and Skin Type Products Grid */
#productGrid, .skin-type-products .grid {
    display: grid;
    grid-template-columns: repeat(1, minmax(0, 1fr));
    gap: 1.5rem;
    padding: 0 1rem;
}
@media (min-width: 768px) {
    #productGrid, .skin-type-products .grid {
        grid-template-columns: repeat(3, minmax(0, 320px));
        justify-content: center;
    }
}
@media (max-width: 640px) {
    .skin-type-card {
        width: 100%;
        max-width: 180px; /* Reduced from 200px */
    }
    .skin-type-card img {
        width: 100%;
        height: 180px; /* Reduced from 200px */
    }
    .skin-type-card p {
        font-size: 1rem; /* Reduced from 1.1rem */
    }
    .skin-type-grid {
        gap: 16px; /* Reduced from 20px */
        flex-wrap: nowrap;
    }
    .product-item {
        max-width: 270px;
    }
    .product-item img {
        height: 150px;
    }
    .product-item h3 {
        font-size: 1.1rem;
    }
    .product-item .stock-status {
        font-size: 0.9rem;
    }
    .product-item .sold-count {
        font-size: 0.85rem;
    }
    .product-item .description-text {
        font-size: 0.85rem;
    }
    .product-item .text-gray-600 {
        font-size: 0.9rem;
    }
    .product-item .text-gray-500 {
        font-size: 0.85rem;
    }
    .product-item .text-red-600 {
        font-size: 0.85rem;
    }
}
.stock-status {
    margin-top: 0.5rem;
    font-size: 0.9rem;
    color: #4b5563;
}
.stock-status.low-stock {
    color: #f59e0b;
}
.stock-status.out-of-stock {
    color: #dc2626;
}
.sold-count {
    margin-top: 0.5rem;
    font-size: 0.9rem;
    color: #6b7280;
}
.description-text {
    margin-top: 0.5rem;
    font-size: 0.9rem;
    color: #4b5563;
}
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}
.modal.active {
    display: flex;
}
.modal-content {
    background-color: white;
    border-radius: 0.375rem;
    max-width: 500px;
    width: 90%;
    padding: 1.5rem;
    position: relative;
    max-height: 90vh;
    overflow-y: auto;
}
.modal-close {
    position: absolute;
    top: 10px;
    right: 10px;
    font-size: 1.5rem;
    cursor: pointer;
    color: #4b5563;
}
.modal-close:hover {
    color:rgb(237, 4, 4);
}
/* Product Popup */
.product-popup {
    display: none;
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) scale(0.8);
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2);
    padding: 1.5rem;
    max-width: 600px;
    width: 90%;
    z-index: 1000;
    opacity: 0;
    transition: opacity 0.3s ease, transform 0.3s ease;
}

.product-popup.active {
    display: block;
    opacity: 1;
    transform: translate(-50%, -50%) scale(1);
}

.product-popup-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6);
    z-index: 999;
}

.product-popup-overlay.active {
    display: block;
}

.product-popup-close {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    background: #ec4899;
    color: #fff;
    font-family: 'Poppins', sans-serif;
    font-size: 1rem;
    width: 2rem;
    height: 2rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 0.2s;
}

.product-popup-close:hover {
    background-color: #db2777;
}

/* Swiper Styles */
.swiper-container {
    width: 100%;
    height: 350px; /* Increased for better visual impact */
    margin-bottom: 1.5rem;
    position: relative;
}

.swiper-slide img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    transition: transform 0.5s ease;
}

.swiper-slide-active img {
    transform: scale(1.02); /* Subtle zoom for active slide */
}

.swiper-button-prev, .swiper-button-next {
    color: #fff;
    background: #ec4899;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.2s, transform 0.2s;
}

.swiper-button-prev:hover, .swiper-button-next:hover {
    background-color: #db2777;
    transform: scale(1.1);
}

.swiper-button-prev::after, .swiper-button-next::after {
    font-size: 1rem; /* Smaller arrows for elegance */
}

.swiper-pagination {
    position: absolute;
    bottom: 10px;
}

.swiper-pagination-bullet {
    background: #d1d5db;
    opacity: 0.7;
    width: 10px;
    height: 10px;
}

.swiper-pagination-bullet-active {
    background: #ec4899;
    opacity: 1;
}

@media (max-width: 640px) {
    .product-popup {
        padding: 1rem;
        max-width: 95%;
    }

    .swiper-container {
        height: 250px; /* Reduced for mobile */
    }

    .swiper-button-prev, .swiper-button-next {
        width: 32px;
        height: 32px;
    }

    .swiper-button-prev::after, .swiper-button-next::after {
        font-size: 0.9rem;
    }

    .swiper-pagination-bullet {
        width: 8px;
        height: 8px;
    }

    .product-popup-close {
        width: 1.5rem;
        height: 1.5rem;
        font-size: 0.9rem;
    }
}


.comment-section {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #e5e7eb;
}
.comment {
    margin-bottom: 1rem;
    padding: 0.5rem;
    border-radius: 0.375rem;
    background: #f9fafb;
}
.comment.reply {
    margin-left: 2rem;
    background: #e0f7fa;
}
.comment p {
    margin: 0.25rem 0;
}
.comment-form {
    margin-top: 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}
.comment-form textarea {
    width: 100%;
    padding: 0.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    resize: vertical;
}
.comment-form input[type="file"] {
    width: 100%;
    padding: 0.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    margin-top: 0.5rem;
}
.comment-form button {
    margin-top: 0.5rem;
    background-color: #ec4899;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.375rem;
    border: none;
    cursor: pointer;
}
.comment-form button:hover {
    background-color: #db2777;
}
.comment-photo {
    max-width: 100px;
    height: auto;
    border-radius: 0.375rem;
    margin-top: 0.5rem;
}
.buy-now-button {
    margin-top: 0.5rem;
    background-color: #10b981;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.375rem;
    text-align: center;
    display: inline-block;
    text-decoration: none;
}
.buy-now-button:hover {
    background-color: #059669;
}
.new-message-indicator {
    display: inline-block;
    background-color: #dc2626;
    color: white;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    text-align: center;
    font-size: 0.8rem;
    line-height: 18px;
    margin-left: 5px;
}
/* New scroll container for all products */
.all-products-scroll-container {
    max-height: 800px; /* Adjust as needed */
    overflow-y: auto;
    padding-right: 15px; /* To prevent scrollbar from overlapping content */
    margin-bottom: 2rem;
}

/* NEW: Mobile-Specific Adjustments */
@media (max-width: 768px) {
    /* Navigation Bar */
    nav .container {
        flex-direction: column; /* Stack items vertically */
        align-items: center;
        text-align: center;
    }

    nav .flex.space-x-4 {
        flex-direction: column; /* Stack nav links vertically */
        gap: 0; /* Corrected: Use gap to remove space between flex items */
        width: 100%;
        margin-top: 1rem;
    }

    nav .flex.space-x-4 a,
    nav .flex.space-x-4 .dropdown {
        padding: 0.5rem 0; /* Adjust padding for vertical layout */
        width: 100%; /* Make links full width */
        border-bottom: 1px solid rgba(255, 255, 255, 0.2); /* Subtle separator */
    }

    nav .flex.space-x-4 a:last-child,
    nav .flex.space-x-4 .dropdown:last-child {
        border-bottom: none; /* No border for the last item */
    }

    #searchForm {
        width: 100%;
        margin-top: 1rem;
    }

    #searchInput {
        width: 100%;
    }

    /* Hero Section */
    .hero-section h1 {
        font-size: 2.5rem; /* Smaller font size for hero title */
    }

    .hero-section p {
        font-size: 1rem; /* Smaller font size for hero description */
    }

    /* General Section Headings */
    h2 {
        font-size: 1.75rem; /* Adjust general section headings */
    }

    /* Skin Type Section */
    .skin-type-grid {
        flex-direction: column; /* Stack skin type cards vertically */
        align-items: center;
        padding: 0; /* Remove horizontal padding */
    }

    .skin-type-card {
        max-width: 90%; /* Allow cards to take more width on small screens */
        margin-bottom: 1.5rem; /* Add space between stacked cards */
    }

    .skin-type-card img {
        height: 150px; /* Adjust image height */
    }

    /* Product Grid - Already adjusted for 640px, but reinforce for 768px if needed */
    #productGrid,
    .skin-type-products .grid {
        grid-template-columns: repeat(1, minmax(0, 1fr)); /* Single column for products */
        padding: 0 1rem; /* Add some side padding */
    }

    .product-item {
        max-width: 100%; /* Allow product items to take full width */
    }

    /* Filter Form */
    .filter-form {
        flex-direction: column; /* Stack filter elements vertically */
        padding: 1rem; /* Add padding */
        gap: 0.75rem; /* Adjust gap */
    }

    .filter-form select,
    .filter-form input,
    .filter-form button {
        width: 100%; /* Make filter elements full width */
    }

    /* Feedback Section */
    .feedback-section .grid {
        grid-template-columns: repeat(1, minmax(0, 1fr)); /* Single column for feedback */
    }

    /* Footer */
    footer .grid {
        grid-template-columns: repeat(1, minmax(0, 1fr)); /* Stack footer columns */
        text-align: center;
    }

    footer div {
        margin-bottom: 1.5rem; /* Add space between footer sections */
    }

    footer div:last-child {
        margin-bottom: 0;
    }

    footer .flex.space-x-4 {
        justify-content: center; /* Center social icons */
    }
}

/* Even smaller screens (e.g., iPhone 5/SE) */
@media (max-width: 480px) {
    .hero-section h1 {
        font-size: 2rem;
    }

    .skin-type-card img {
        height: 120px;
    }
}
    </style>
</head>
<body class="bg-gray-100">
    <nav class="bg-pink-600 text-white p-4">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="index.php" class="hover:text-pink-200">Home</a>
                <a href="#about" class="hover:text-pink-200">About Us</a>
                <a href="shops.php" class="hover:text-pink-200">Shops</a>
                <a href="login.php" class="hover:text-pink-200">Login/Signup</a>
                <form id="searchForm" action="search.php" method="GET" class="flex items-center">
                    <input type="text" name="query" id="searchInput" placeholder="Search Products" class="p-2 rounded text-black focus:outline-none" autocomplete="off">
                </form>
            </div>
        </div>
    </nav>
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mx-auto max-w-2xl mt-4">
            <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mx-auto max-w-2xl mt-4">
            <p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
            <?php unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <div class="modal" id="productModal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal()">×</span>
            <div id="modalContent"></div>
            <div class="comment-section" id="commentSection">
                <h3 class="text-lg font-semibold mb-4">Comments</h3>
                <div id="commentsList"></div>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <form id="commentForm" class="comment-form" enctype="multipart/form-data">
                        <input type="hidden" id="productId" name="product_id">
                        <textarea id="commentText" name="comment" placeholder="Add a comment..." required></textarea>
                        <input type="file" id="commentPhoto" name="photo" accept="image/jpeg,image/png,image/gif" class="mt-2">
                        <button type="submit">Post Comment</button>
                    </form>
                <?php else: ?>
                    <p class="text-gray-600">Please <a href="login.php" class="text-pink-600 hover:underline">log in</a> to post a comment.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

<section class="relative py-20 text-center overflow-hidden hero-section">
    <div class="absolute inset-0 w-full h-full">
        <video autoplay muted loop class="w-full h-full object-cover">
            <source src="video3.mp4" type="video/mp4">
            Your browser does not support the video tag.
        </video>
        <div class="absolute inset-0 bg-black opacity-30"></div>
    </div>
    <div class="container mx-auto relative z-10">
        <h1 class="text-4xl font-bold mb-4 text-white">Welcome to GlamGo</h1>
        <p class="text-lg mb-6 text-white">Discover the best cosmetics delivered to your doorstep!</p>
        <a href="shops.php" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700">Shop Now</a>
    </div>
</section>

    <section id="about" class="bg-white py-16">
        <div class="container mx-auto px-4">
            <h2 class="text-2xl font-bold mb-6 text-center">About Us</h2>
           <div class="max-w-3xl mx-auto text-center text-gray-700">
                <p class="mb-4">
                    At <strong>GlamGo</strong>, we believe that beauty should be accessible, effortless, and delivered right to your doorstep.
                    We're a cosmetic delivery platform that connects you with trusted beauty shops across the island, bringing you 
                    the latest products, expert recommendations, and unbeatable convenience.
                </p>
                <p>
                    Whether you're searching for skincare, makeup, haircare, or personal grooming items, GlamGo ensures a seamless shopping experience.
                    We partner with local shops to support small businesses while delivering top-notch service to you.
                </p>
            </div>
        </div>
    </section>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Browse by Your Skin Type</h2>
        <div class="skin-type-section">
            <div class="skin-type-grid">
                <div class="skin-type-card" data-skin-type="combination">
                    <img src="combination.png" alt="Combination Skin">
                    <p>Combination Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="sensitive">
                    <img src="sensitive2.jpg" alt="Sensitive Skin">
                    <p>Sensitive Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="dry">
                    <img src="dry.jpg" alt="Dry Skin">
                    <p>Dry Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="normal">
                    <img src="normal.jpg" alt="Normal Skin">
                    <p>Normal Skin</p>
                </div>
                <div class="skin-type-card" data-skin-type="oily">
                    <img src="oily.jpg" alt="Oily Skin">
                    <p>Oily Skin</p>
                </div>
            </div>
            <div class="skin-type-products" id="skinTypeProducts">
                <div class="grid"></div>
            </div>
        </div>
    </section>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">All Products</h2>
        <nav class="menu-bar">
            <div class="dropdown">
                <a href="#" data-filter="category">Womens</a>
                <div class="dropdown-content" id="womensDropdown">
                    <?php
                    $sql_womens = "SELECT DISTINCT name FROM products WHERE category = 'women' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_womens);
                    if ($stmt === false) {
                        error_log("Prepare failed for womens categories: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for womens categories: " . $stmt->error);
                        }
                        $result_womens = $stmt->get_result();
                        while ($row = $result_womens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="category">Mens</a>
                <div class="dropdown-content" id="mensDropdown">
                    <?php
                    $sql_mens = "SELECT DISTINCT name FROM products WHERE category = 'men' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_mens);
                    if ($stmt === false) {
                        error_log("Prepare failed for mens categories: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for mens categories: " . $stmt->error);
                        }
                        $result_mens = $stmt->get_result();
                        while ($row = $result_mens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="category">Childrens</a>
                <div class="dropdown-content" id="childrensDropdown">
                    <?php
                    $sql_childrens = "SELECT DISTINCT name FROM products WHERE category = 'children' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_childrens);
                    if ($stmt === false) {
                        error_log("Prepare failed for childrens categories: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for childrens categories: " . $stmt->error);
                        }
                        $result_childrens = $stmt->get_result();
                        while ($row = $result_childrens->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Natural Products</a>
                <div class="dropdown-content" id="naturalProductsDropdown">
                    <?php
                    $sql_natural = "SELECT DISTINCT name FROM products WHERE type = 'natural_products' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_natural);
                    if ($stmt === false) {
                        error_log("Prepare failed for natural products: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for natural products: " . $stmt->error);
                        }
                        $result_natural = $stmt->get_result();
                        while ($row = $result_natural->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Gifts & Deals</a>
                <div class="dropdown-content" id="giftsDealsDropdown">
                    <?php
                    $sql_gifts = "SELECT DISTINCT name FROM products WHERE type = 'gift_items' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_gifts);
                    if ($stmt === false) {
                        error_log("Prepare failed for gift items: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for gift items: " . $stmt->error);
                        }
                        $result_gifts = $stmt->get_result();
                        while ($row = $result_gifts->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="type">Grooming Tools</a>
                <div class="dropdown-content" id="groomingToolsDropdown">
                    <?php
                    $sql_grooming = "SELECT DISTINCT name FROM products WHERE type = 'grooming_tools' ORDER BY name ASC";
                    $stmt = $conn->prepare($sql_grooming);
                    if ($stmt === false) {
                        error_log("Prepare failed for grooming tools: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for grooming tools: " . $stmt->error);
                        }
                        $result_grooming = $stmt->get_result();
                        while ($row = $result_grooming->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="product" data-value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
            <div class="dropdown">
                <a href="#" data-filter="brand">Brands</a>
                <div class="dropdown-content" id="brandsDropdown">
                    <?php
                    $sql_brands = "SELECT DISTINCT brand FROM products ORDER BY brand ASC";
                    $stmt = $conn->prepare($sql_brands);
                    if ($stmt === false) {
                        error_log("Prepare failed for brands: " . $conn->error);
                    } else {
                        if (!$stmt->execute()) {
                            error_log("Execute failed for brands: " . $stmt->error);
                        }
                        $result_brands = $stmt->get_result();
                        while ($row = $result_brands->fetch_assoc()) {
                            echo '<div class="dropdown-item" data-filter="brand" data-value="' . htmlspecialchars($row['brand']) . '">' . htmlspecialchars($row['brand']) . '</div>';
                        }
                        $stmt->close();
                    }
                    ?>
                </div>
            </div>
        </nav>
        <form id="filterForm" class="filter-form">
            <select id="filterName" name="name">
                <option value="">All Names</option>
                <?php
                $sql_names = "SELECT DISTINCT name FROM products ORDER BY name ASC";
                $stmt = $conn->prepare($sql_names);
                if ($stmt === false) {
                    error_log("Prepare failed for product names: " . $conn->error);
                } else {
                    if (!$stmt->execute()) {
                        error_log("Execute failed for product names: " . $stmt->error);
                    }
                    $result_names = $stmt->get_result();
                    while ($row = $result_names->fetch_assoc()) {
                        echo '<option value="' . htmlspecialchars($row['name']) . '">' . htmlspecialchars($row['name']) . '</option>';
                    }
                    $stmt->close();
                }
                ?>
            </select>
            <input type="number" id="filterMinPrice" name="min_price" placeholder="Min Price" min="0" step="0.01">
            <input type="number" id="filterMaxPrice" name="max_price" placeholder="Max Price" min="0" step="0.01">
            <select id="filterBrand" name="brand">
                <option value="">All Brands</option>
                <?php
                $sql_brands = "SELECT DISTINCT brand FROM products ORDER BY brand ASC";
                $stmt = $conn->prepare($sql_brands);
                if ($stmt === false) {
                    error_log("Prepare failed for filter brands: " . $conn->error);
                } else {
                    if (!$stmt->execute()) {
                        error_log("Execute failed for filter brands: " . $stmt->error);
                    }
                    $result_brands = $stmt->get_result();
                    while ($row = $result_brands->fetch_assoc()) {
                        echo '<option value="' . htmlspecialchars($row['brand']) . '">' . htmlspecialchars($row['brand']) . '</option>';
                    }
                    $stmt->close();
                }
                ?>
            </select>
            <select id="filterDistrict" name="district">
                <option value="">All Districts</option>
                <?php
                $sql_districts = "SELECT DISTINCT district FROM shops ORDER BY district ASC";
                $stmt = $conn->prepare($sql_districts);
                if ($stmt === false) {
                    error_log("Prepare failed for districts: " . $conn->error);
                } else {
                    if (!$stmt->execute()) {
                        error_log("Execute failed for districts: " . $stmt->error);
                    }
                    $result_districts = $stmt->get_result();
                    while ($row = $result_districts->fetch_assoc()) {
                        echo '<option value="' . htmlspecialchars($row['district']) . '">' . htmlspecialchars($row['district']) . '</option>';
                    }
                    $stmt->close();
                }
                ?>
            </select>
            <button type="button" onclick="applyFilters()">Apply Filters</button>
        </form>
        <div class="all-products-scroll-container"> <div class="grid grid-cols-1 md:grid-cols-3 gap-6" id="productGrid">
                <?php
                $sql_products = "SELECT p.*, s.name AS shop_name, s.district
                                 FROM products p
                                 JOIN shops s ON p.shop_id = s.id";
                $stmt = $conn->prepare($sql_products);
                if ($stmt === false) {
                    // Log error instead of dying in production
                    error_log("Prepare failed for all products: " . $conn->error);
                    echo '<p class="text-center text-red-600">Error loading products.</p>';
                } else {
                    if (!$stmt->execute()) {
                        error_log("Execute failed for all products: " . $stmt->error);
                        echo '<p class="text-center text-red-600">Error loading products.</p>';
                    }
                    $result = $stmt->get_result();
                    if ($result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            echo '
                            <div class="bg-white p-4 rounded shadow product-item"
                                 data-id="' . htmlspecialchars($row['id']) . '"
                                 data-category="' . htmlspecialchars($row['category']) . '"
                                 data-type="' . htmlspecialchars($row['type']) . '"
                                 data-brand="' . htmlspecialchars($row['brand']) . '"
                                 data-name="' . htmlspecialchars($row['name']) . '"
                                 data-skin-type="' . htmlspecialchars($row['skin_type'] ?? '') . '"
                                 data-stock-type="' . htmlspecialchars($row['stock_type'] ?? 'in_stock') . '"
                                 data-quantity="' . htmlspecialchars($row['quantity'] ?? 0) . '"
                                 data-sold-count="' . htmlspecialchars($row['sold_count'] ?? 0) . '"
                                 data-price="' . htmlspecialchars($row['price']) . '"
                                 data-district="' . htmlspecialchars($row['district']) . '"
                                 data-discount="' . htmlspecialchars($row['discount'] ?? '0') . '"
                                 data-description="' . htmlspecialchars($row['description'] ?? '') . '">
                                    <img src="' . htmlspecialchars($row['image']) . '" alt="' . htmlspecialchars($row['name']) . '" class="w-full h-48 object-cover mb-4">
                                    <h3 class="text-lg font-semibold">' . htmlspecialchars($row['name']) . '</h3>
                                    <p class="description-text">' . (!empty($row['description']) ? htmlspecialchars($row['description']) : 'No description') . '</p>
                                    <p class="text-gray-600">LKR ' . htmlspecialchars($row['price']) . '</p>';
                            if ($row['category'] !== 'all') {
                                echo '<p class="text-gray-500 text-sm">For ' . ucfirst(htmlspecialchars($row['category'])) . '</p>';
                            }
                            if (isset($row['discount']) && $row['discount'] > 0) {
                                echo '<p class="text-red-600 text-sm">' . htmlspecialchars($row['discount']) . '% Off</p>';
                            }
                            if ($row['type'] !== 'other') {
                                echo '<p class="text-gray-500 text-sm">' . ucfirst(str_replace('_', ' ', htmlspecialchars($row['type']))) . '</p>';
                            }
                            echo '<p class="text-gray-500 text-sm">Brand: ' . htmlspecialchars($row['brand']) . '</p>';
                            echo '<p class="text-gray-500 text-sm">Shop: ' . htmlspecialchars($row['shop_name']) . '</p>';
                            echo '<p class="text-gray-500 text-sm">District: ' . htmlspecialchars($row['district']) . '</p>';
                            if (($row['sold_count'] ?? 0) > 0) {
                                echo '<p class="sold-count">Sold: ' . htmlspecialchars($row['sold_count']) . ' units</p>';
                            }
                            if (($row['stock_type'] ?? 'in_stock') === 'low_stock') {
                                echo '<p class="stock-status low-stock">Low Stock: ' . htmlspecialchars($row['quantity']) . ' left</p>';
                            } elseif (($row['stock_type'] ?? 'in_stock') === 'out_of_stock') {
                                echo '<p class="stock-status out-of-stock">Out of Stock</p>';
                            }
                            echo '<a href="user_cart.php?action=add&id=' . htmlspecialchars($row['id']) . '" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 mt-4 inline-block">Add to Cart</a>
                                         <a href="user_cart.php?action=buy_now&id=' . htmlspecialchars($row['id']) . '" class="buy-now-button mt-2 inline-block">Buy Now</a>
                                     </div>';
                        }
                    } else {
                        echo '<p class="text-center text-gray-600">No products available.</p>';
                    }
                    $stmt->close();
                }
                ?>
            </div>
        </div>
    </section>

    <?php if (!empty($feedbacks)): ?>
        <section class="container mx-auto py-10 feedback-section">
            <h2 class="text-2xl font-bold mb-6 text-center">Customers Feedbacks</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-4xl mx-auto">
                <?php foreach ($feedbacks as $feedback): ?>
                    <div class="bg-white p-6 rounded-lg shadow">
                        <p class="font-semibold"><?php echo htmlspecialchars($feedback['name']); ?></p>
                        <p class="text-gray-600 text-sm mb-2"> <?php echo htmlspecialchars($feedback['created_at']); ?></p>
                        <div class="star-display mb-2">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span class="<?php echo $i <= $feedback['rating'] ? 'text-yellow-500' : 'text-gray-300'; ?>">★</span>
                            <?php endfor; ?>
                        </div>
                        <p class="text-gray-700"><?php echo htmlspecialchars($feedback['feedback']); ?></p>
                        <?php if (!empty($feedback['photo'])): ?>
                            <img src="<?php echo htmlspecialchars($feedback['photo']); ?>" alt="Feedback Photo" class="feedback-photo">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

<footer class="bg-pink-600 text-white p-6">
        <div class="container mx-auto">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <h3 class="text-lg font-bold mb-4">Quick Links</h3>
                    <ul class="space-y-2">
                        <li><a href="index.php" class="hover:text-pink-200">Home</a></li>
                        <li><a href="#about" class="hover:text-pink-200">About Us</a></li>
                        <li><a href="shops.php" class="hover:text-pink-200">Shops</a></li>
                        <li><a href="login.php" class="hover:text-pink-200">Login/Signup</a></li>
                    </ul>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-4">Contact Us</h3>
                    <p class="mb-2">Address: 123 Beauty Lane, Colombo 00700, Sri Lanka</p>
                    <p class="mb-2">Email: support@glamgo.lk</p>
                    <p>Phone: +94 112 345 678</p>
                </div>
                <div>
                    <h3 class="text-lg font-bold mb-4">Follow Us</h3>
                    <div class="flex space-x-4">
                        <a href="https://www.facebook.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-facebook-f text-xl"></i>
                        </a>
                        <a href="https://www.instagram.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-instagram text-xl"></i>
                        </a>
                        <a href="https://www.tiktok.com/@glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-tiktok text-xl"></i>
                        </a>
                        <a href="https://www.twitter.com/glamgo" target="_blank" class="hover:text-pink-200">
                            <i class="fab fa-twitter text-xl"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="mt-6 text-center">
                <p>© 2025 GlamGo. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="https://unpkg.com/swiper/swiper-bundle.min.js"></script>
    <script>
        const searchInput = document.getElementById('searchInput');
        const searchForm = document.getElementById('searchForm');
        let typingTimer;
        const typingDelay = 500;

        searchInput.addEventListener('input', () => {
            clearTimeout(typingTimer);
            if (searchInput.value.trim().length > 1) {
                typingTimer = setTimeout(() => {
                    searchForm.submit();
                }, typingDelay);
            }
        });

        // Event listener for dropdown items (product names/brands within dropdowns)
        document.querySelectorAll('.menu-bar .dropdown-item').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();

                const filterValue = item.getAttribute('data-value');

                // Determine the actual filter category/type from the parent <a> tag
                const parentDropdownLink = item.closest('.dropdown')?.querySelector('a[data-filter]');
                if (parentDropdownLink) {
                    const parentFilterCategory = parentDropdownLink.getAttribute('data-filter'); // e.g., "category", "type", "brand"

                    // Clear other filter form elements to prevent conflicting filters
                    document.getElementById('filterName').value = '';
                    document.getElementById('filterMinPrice').value = '';
                    document.getElementById('filterMaxPrice').value = '';
                    document.getElementById('filterBrand').value = '';
                    document.getElementById('filterDistrict').value = '';

                    if (parentFilterCategory === 'category' || parentFilterCategory === 'type') {
                        // For "Womens", "Mens", "Childrens", "Natural Products", "Gifts & Deals", "Grooming Tools"
                        // The dropdown item's data-value is the product name
                        document.getElementById('filterName').value = filterValue;
                    } else if (parentFilterCategory === 'brand') {
                        // For "Brands" dropdown
                        document.getElementById('filterBrand').value = filterValue;
                    }
                }

                // Close all dropdowns after selection
                document.querySelectorAll('.dropdown-content').forEach(content => {
                    content.style.display = 'none';
                });

                // Hide skin type products if a general filter is applied
                document.getElementById('skinTypeProducts').classList.remove('active');
                document.querySelectorAll('.skin-type-card').forEach(c => c.classList.remove('selected'));
                currentSkinType = null; // Reset skin type filter

                // Now, apply all filters based on the updated form values
                applyFilters();
            });
        });

        // Event listener for main dropdown headers (Womens, Mens, Natural Products, etc.)
        document.querySelectorAll('.menu-bar .dropdown > a').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation(); // Prevent document click listener from immediately closing it

                const dropdownContent = this.nextElementSibling;
                document.querySelectorAll('.dropdown-content').forEach(content => {
                    if (content !== dropdownContent) {
                        content.style.display = 'none'; // Close other dropdowns
                    }
                });
                // Toggle the display of the clicked dropdown
                dropdownContent.style.display = dropdownContent.style.display === 'block' ? 'none' : 'block';
            });
        });

        // Add logic to close dropdowns when clicking outside
        document.addEventListener('click', (e) => {
            document.querySelectorAll('.dropdown').forEach(dropdown => {
                if (!dropdown.contains(e.target)) {
                    dropdown.querySelector('.dropdown-content').style.display = 'none';
                }
            });
        });


        let currentSkinType = null;
        const skinTypeProductsContainer = document.getElementById('skinTypeProducts');
        const skinTypeProductsGrid = skinTypeProductsContainer.querySelector('.grid');

        document.querySelectorAll('.skin-type-card').forEach(card => {
            card.addEventListener('click', () => {
                const skinType = card.getAttribute('data-skin-type');

                // Clear any existing general product filters
                document.getElementById('filterName').value = '';
                document.getElementById('filterMinPrice').value = '';
                document.getElementById('filterMaxPrice').value = '';
                document.getElementById('filterBrand').value = '';
                document.getElementById('filterDistrict').value = '';

                if (currentSkinType === skinType) {
                    // If clicking the same skin type, deselect and hide products
                    card.classList.remove('selected');
                    skinTypeProductsContainer.classList.remove('active');
                    skinTypeProductsGrid.innerHTML = '';
                    currentSkinType = null;
                    document.querySelectorAll('#productGrid .product-item').forEach(item => item.classList.remove('hidden')); // Show all general products
                } else {
                    // Deselect all other skin type cards
                    document.querySelectorAll('.skin-type-card').forEach(c => c.classList.remove('selected'));
                    // Select the clicked card
                    card.classList.add('selected');
                    currentSkinType = skinType;

                    skinTypeProductsGrid.innerHTML = ''; // Clear previous skin type products
                    const allProductItems = document.querySelectorAll('#productGrid .product-item'); // Get all products from the main grid
                    let hasProducts = false;

                    allProductItems.forEach(item => {
                        const itemSkinType = item.getAttribute('data-skin-type');
                        if (itemSkinType === skinType) {
                            const clone = item.cloneNode(true); // Clone the product item
                            const stockType = clone.getAttribute('data-stock-type');
                            const quantity = parseInt(clone.getAttribute('data-quantity'), 10);
                            const soldCount = parseInt(clone.getAttribute('data-sold-count'), 10);

                            // Ensure cloned elements have correct stock/sold info updated
                            let stockStatusElement = clone.querySelector('.stock-status');
                            if (!stockStatusElement) {
                                stockStatusElement = document.createElement('p');
                                stockStatusElement.className = 'stock-status';
                                clone.appendChild(stockStatusElement);
                            }
                            stockStatusElement.classList.remove('low-stock', 'out-of-stock'); // Clear previous classes
                            if (stockType === 'low_stock') {
                                stockStatusElement.textContent = `Low Stock: ${quantity} left`;
                                stockStatusElement.classList.add('low-stock');
                            } else if (stockType === 'out_of_stock') {
                                stockStatusElement.textContent = 'Out of Stock';
                                stockStatusElement.classList.add('out-of-stock');
                            } else {
                                stockStatusElement.textContent = ''; // Clear if in stock
                            }


                            let soldCountElement = clone.querySelector('.sold-count');
                            if (!soldCountElement) {
                                soldCountElement = document.createElement('p');
                                soldCountElement.className = 'sold-count';
                                clone.appendChild(soldCountElement);
                            }
                            if (soldCount > 0) {
                                soldCountElement.textContent = `Sold: ${soldCount} units`;
                            } else {
                                soldCountElement.textContent = ''; // Clear if no sales
                            }

                            clone.classList.remove('hidden'); // Ensure the cloned item is visible
                            skinTypeProductsGrid.appendChild(clone);
                            hasProducts = true;

                            // Re-attach click listener for modal to the cloned element
                            clone.addEventListener('click', (e) => {
                                if (e.target.tagName !== 'A') { // Prevent modal if an anchor tag (cart/buy now) is clicked
                                    openModal(clone);
                                }
                            });
                        }
                    });

                    // Hide main product grid when skin type filter is active
                    allProductItems.forEach(item => item.classList.add('hidden'));

                    if (hasProducts) {
                        skinTypeProductsContainer.classList.add('active');
                    } else {
                        skinTypeProductsGrid.innerHTML = '<p class="text-center text-gray-600 col-span-full">No products available for this skin type.</p>';
                        skinTypeProductsContainer.classList.add('active');
                    }
                }
            });
        });


        function openModal(product) {
            const modal = document.getElementById('productModal');
            const modalContent = document.getElementById('modalContent');
            const productId = product.getAttribute('data-id');
            const stockType = product.getAttribute('data-stock-type');
            const quantity = parseInt(product.getAttribute('data-quantity'), 10);
            const soldCount = parseInt(product.getAttribute('data-sold-count'), 10);
            const discount = parseInt(product.getAttribute('data-discount'), 10);
            const description = product.getAttribute('data-description');
            const shopNameElement = product.querySelector('p:nth-child(8)'); // Assuming it's the 8th <p> tag within product-item
            const shopName = shopNameElement ? shopNameElement.textContent.replace('Shop: ', '') : 'N/A'; // Get shop name from displayed text

            fetch(`get_product_photos.php?product_id=${productId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Failed to fetch product photos');
                    }
                    return response.json();
                })
                .then(photos => {
                    const allPhotos = [product.querySelector('img').src, ...photos.map(p => p.photo_url)];
                    modalContent.innerHTML = `
                        <div class="swiper-container">
                            <div class="swiper-wrapper">
                                ${allPhotos.map(photo => `
                                    <div class="swiper-slide">
                                        <img src="${photo}" alt="${product.getAttribute('data-name')}">
                                    </div>
                                `).join('')}
                            </div>
                            <div class="swiper-button-prev"></div>
                            <div class="swiper-button-next"></div>
                            <div class="swiper-pagination"></div>
                        </div>
                        <h2 class="text-xl font-bold mb-2">${product.getAttribute('data-name')}</h2>
                        <p class="description-text mb-2">${description ? description : 'No description'}</p>
                        <p class="text-gray-600 mb-2">LKR ${product.getAttribute('data-price')}</p>
                        ${product.getAttribute('data-category') !== 'all' ? `<p class="text-gray-500 text-sm mb-2">For ${product.getAttribute('data-category').charAt(0).toUpperCase() + product.getAttribute('data-category').slice(1)}</p>` : ''}
                        ${discount > 0 ? `<p class="text-red-600 text-sm mb-2">${discount}% Off</p>` : ''}
                        ${product.getAttribute('data-type') !== 'other' ? `<p class="text-gray-500 text-sm mb-2">${product.getAttribute('data-type').replace(/_/g, ' ').split(' ').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ')}</p>` : ''}
                        <p class="text-gray-500 text-sm mb-2">Brand: ${product.getAttribute('data-brand')}</p>
                        <p class="text-gray-500 text-sm mb-2">Shop: ${shopName}</p>
                        <p class="text-gray-500 text-sm mb-2">District: ${product.getAttribute('data-district')}</p>
                        ${soldCount > 0 ? `<p class="sold-count mb-2">Sold: ${soldCount} units</p>` : ''}
                        ${stockType === 'low_stock' ? `<p class="stock-status low-stock mb-2">Low Stock: ${quantity} left</p>` : stockType === 'out_of_stock' ? `<p class="stock-status out-of-stock mb-2">Out of Stock</p>` : ''}
                        <a href="user_cart.php?action=add&id=${product.getAttribute('data-id')}" class="bg-pink-600 text-white py-2 px-4 rounded hover:bg-pink-700 inline-block w-full text-center">Add to Cart</a>
                        <a href="user_cart.php?action=buy_now&id=${product.getAttribute('data-id')}" class="buy-now-button mt-2 inline-block w-full text-center">Buy Now</a>
                    `;
                    document.getElementById('productId').value = productId;
                    modal.classList.add('active');

                    new Swiper('.swiper-container', {
                        navigation: {
                            nextEl: '.swiper-button-next',
                            prevEl: '.swiper-button-prev',
                        },
                        pagination: {
                            el: '.swiper-pagination',
                            clickable: true,
                        },
                        loop: true,
                    });

                    loadComments(productId);
                })
                .catch(error => {
                    console.error('Error fetching photos:', error);
                    alert('Failed to load product details. Please try again.');
                });
        }

        function closeModal() {
            const modal = document.getElementById('productModal');
            modal.classList.remove('active');
            document.getElementById('commentsList').innerHTML = '';
        }

        document.querySelectorAll('.product-item').forEach(item => {
            item.addEventListener('click', (e) => {
                if (e.target.tagName !== 'A') { // Prevent modal if an anchor tag (cart/buy now) is clicked
                    openModal(item);
                }
            });
        });

        document.getElementById('productModal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('productModal')) {
                closeModal();
            }
        });

        function loadComments(productId) {
            fetch(`fetch_comments.php?product_id=${productId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    const commentsList = document.getElementById('commentsList');
                    commentsList.innerHTML = '';
                    if (data.status === 'success' && Array.isArray(data.data)) {
                        const commentsMap = new Map();
                        data.data.forEach(comment => {
                            // Only add top-level comments or replies whose parent is known
                            if (!comment.parent_comment_id) {
                                commentsMap.set(comment.id, { ...comment, replies: [] });
                            }
                        });

                        // Populate replies separately after all top-level comments are mapped
                        data.data.forEach(comment => {
                            if (comment.parent_comment_id && commentsMap.has(comment.parent_comment_id)) {
                                commentsMap.get(comment.parent_comment_id).replies.push(comment);
                            }
                        });

                        commentsMap.forEach((comment) => { // Iterate over values (comments) directly
                            const commentDiv = document.createElement('div');
                            commentDiv.className = 'comment';
                            commentDiv.innerHTML = `
                                <p><strong>${comment.commenter_name}</strong> (${comment.created_at})</p>
                                <p>${comment.comment}</p>
                                ${comment.photo ? `<img src="${comment.photo}" alt="Comment Photo" class="comment-photo">` : ''}
                            `;

                            if (comment.replies.length > 0) {
                                const repliesDiv = document.createElement('div');
                                comment.replies.forEach(reply => {
                                    const replyDiv = document.createElement('div');
                                    replyDiv.className = 'comment reply';
                                    replyDiv.innerHTML = `
                                        <p><strong>${reply.commenter_name}</strong> (${reply.created_at})</p>
                                        <p>${reply.comment}</p>
                                        ${reply.photo ? `<img src="${reply.photo}" alt="Reply Photo" class="comment-photo">` : ''}
                                    `;
                                    repliesDiv.appendChild(replyDiv);
                                });
                                commentDiv.appendChild(repliesDiv);
                            }

                            commentsList.appendChild(commentDiv);
                        });

                        commentsList.scrollTop = commentsList.scrollHeight;
                    } else {
                        // Display message if no comments or if data.data is not an array
                        commentsList.innerHTML = '<p class="text-gray-600">No comments yet.</p>';
                        // alert(data.message || 'Failed to load comments. Please try again.'); // Keep alert for actual errors
                    }
                })
                .catch(error => {
                    console.error('Error fetching comments:', error);
                    alert('Failed to load comments. Please try again.');
                });
        }

        document.getElementById('commentForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch('submit_comment.php', {
                method: 'POST',
                body: formData
            })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        document.getElementById('commentText').value = '';
                        document.getElementById('commentPhoto').value = '';
                        loadComments(document.getElementById('productId').value);
                    } else {
                        alert(data.message || 'Failed to post comment.');
                    }
                })
                .catch(error => {
                    console.error('Error submitting comment:', error);
                    alert('Failed to submit comment. Please try again.');
                });
        });

        // Auto-refresh comments every 5 seconds if modal is active
        setInterval(() => {
            if (document.getElementById('productModal').classList.contains('active')) {
                loadComments(document.getElementById('productId').value);
            }
        }, 5000);

        function applyFilters() {
            const filterName = document.getElementById('filterName').value.toLowerCase();
            const minPrice = parseFloat(document.getElementById('filterMinPrice').value) || 0;
            const maxPrice = parseFloat(document.getElementById('filterMaxPrice').value) || Infinity;
            const filterBrand = document.getElementById('filterBrand').value.toLowerCase();
            const filterDistrict = document.getElementById('filterDistrict').value.toLowerCase();
            const productItems = document.querySelectorAll('#productGrid .product-item');
            const productGrid = document.getElementById('productGrid');
            let visibleProductsCount = 0;

            // Ensure skin type products are hidden when general filters are applied
            document.getElementById('skinTypeProducts').classList.remove('active');
            document.querySelectorAll('.skin-type-card').forEach(c => c.classList.remove('selected'));
            currentSkinType = null;

            // Remove existing "No products available" message
            const existingNoProductsMessage = document.getElementById('noProductsMessage');
            if (existingNoProductsMessage) {
                existingNoProductsMessage.remove();
            }

            productItems.forEach(item => {
                const name = item.getAttribute('data-name').toLowerCase();
                const price = parseFloat(item.getAttribute('data-price'));
                const brand = item.getAttribute('data-brand').toLowerCase();
                const district = item.getAttribute('data-district').toLowerCase();

                const nameMatch = !filterName || name.includes(filterName);
                const priceMatch = price >= minPrice && price <= maxPrice;
                const brandMatch = !filterBrand || brand === filterBrand;
                const districtMatch = !filterDistrict || district === filterDistrict;

                const isVisible = (nameMatch && priceMatch && brandMatch && districtMatch);
                item.classList.toggle('hidden', !isVisible);
                if (isVisible) {
                    visibleProductsCount++;
                }
            });

            if (visibleProductsCount === 0) {
                const noProductsMessage = document.createElement('p');
                noProductsMessage.id = 'noProductsMessage';
                noProductsMessage.className = 'text-center text-red-600 col-span-full';
                noProductsMessage.textContent = 'No products available for the selected filters.';
                productGrid.appendChild(noProductsMessage);
            }
        }
    </script>
</body>
</html>
<?php
// Close the database connection at the very end of the script
if (isset($conn)) {
    $conn->close();
}
?>