<?php
session_start();
include 'db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle feedback deletion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_feedback']) && isset($_POST['feedback_id'])) {
    $feedback_id = $_POST['feedback_id'];
    $stmt = $conn->prepare("DELETE FROM feedback WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $feedback_id, $user_id);
    $stmt->execute();
    $stmt->close();
    $_SESSION['success_message'] = "Feedback deleted successfully.";
    header("Location: feedback.php");
    exit();
}

// Handle feedback update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_feedback']) && isset($_POST['feedback_id'])) {
    $feedback_id = $_POST['feedback_id'];
    $name = $_POST['name'];
    $feedback_text = $_POST['feedback'];
    $rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
    $photo = $_POST['photo'] ?? ''; // Keep existing photo if not updated

    // Validate rating
    if ($rating < 1 || $rating > 5) {
        $_SESSION['error_message'] = "Invalid rating value.";
        header("Location: feedback.php");
        exit();
    }

    // Handle photo upload if new file is provided
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $photo = 'Uploads/' . uniqid() . '_' . basename($_FILES['photo']['name']);
        move_uploaded_file($_FILES['photo']['tmp_name'], $photo);
    }

    $stmt = $conn->prepare("UPDATE feedback SET name = ?, feedback = ?, rating = ?, photo = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ssisii", $name, $feedback_text, $rating, $photo, $feedback_id, $user_id);
    $stmt->execute();
    $stmt->close();
    $_SESSION['success_message'] = "Feedback updated successfully.";
    header("Location: feedback.php");
    exit();
}

// Fetch all feedback for the logged-in user
$sql_feedback = "SELECT f.id AS feedback_id, f.name, f.feedback, f.rating, f.photo, f.created_at, o.id AS order_id 
                 FROM feedback f 
                 LEFT JOIN orders o ON f.order_id = o.id 
                 WHERE f.user_id = ? 
                 ORDER BY f.created_at DESC";
$stmt = $conn->prepare($sql_feedback);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result_feedback = $stmt->get_result();
$feedbacks = $result_feedback->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch completed orders without feedback
$sql_orders = "SELECT o.id AS order_id, o.order_date 
               FROM orders o 
               LEFT JOIN feedback f ON o.id = f.order_id 
               WHERE o.user_id = ? AND o.status = 'complete' AND f.id IS NULL";
$stmt = $conn->prepare($sql_orders);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result_orders = $stmt->get_result();
$completed_orders = $result_orders->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .feedback-card, .submit-form-card {
            background: #fff;
            border-radius: 0.375rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            transition: transform 0.2s;
        }
        .feedback-card:hover {
            transform: translateY(-2px);
        }
        .feedback-photo {
            max-width: 100px;
            height: auto;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .feedback-photo-fallback {
            width: 100px;
            height: 100px;
            background-color: #e5e7eb;
            display: none;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-size: 0.75rem;
            border-radius: 0.375rem;
            margin-top: 0.5rem;
        }
        .update-form {
            display: none;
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
            transition: color 0.2s;
        }
        .star-rating input:checked ~ label,
        .star-rating label:hover,
        .star-rating label:hover ~ label {
            color: #f59e0b;
        }
        .star-display {
            color: #f59e0b;
            font-size: 1.25rem;
        }
        .action-buttons {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            flex-wrap: wrap;
        }
        .submit-btn, .update-btn {
            background-color: #ec4899;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .submit-btn:hover, .update-btn:hover {
            background-color: #db2777;
        }
        .delete-btn {
            background-color: #dc2626;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .delete-btn:hover {
            background-color: #b91c1c;
        }
        .cancel-btn {
            background-color: #6b7280;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.2s;
        }
        .cancel-btn:hover {
            background-color: #4b5563;
        }
        .icon-text i {
            font-size: 1.1rem;
            color: white;
        }
        .error-border {
            border-color: #ef4444;
        }
        .dropdown-content {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background-color: white;
            min-width: 300px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-radius: 0.375rem;
            z-index: 10;
            max-height: 300px;
            overflow-y: auto;
        }
        .dropdown:hover .dropdown-content {
            display: block;
        }
        .activity-item {
            padding: 0.75rem;
            border-bottom: 1px solid #e5e7eb;
            color: #4b5563;
        }
        footer {
            background-color: #ec4899;
            color: white;
            padding: 1.5rem;
            text-align: center;
            margin-top: 2rem;
        }
        @media (max-width: 640px) {
            .feedback-card, .submit-form-card {
                padding: 1rem;
            }
            .feedback-photo, .feedback-photo-fallback {
                max-width: 80px;
                height: 80px;
            }
            .action-buttons {
                flex-direction: column;
                align-items: flex-start;
            }
            .submit-btn, .update-btn, .delete-btn, .cancel-btn {
                padding: 0.5rem;
                width: 100%;
                justify-content: center;
            }
            .dropdown-content {
                min-width: 100%;
                right: 0;
            }
        }
    </style>
    <script>
        function handleImageError(img) {
            img.style.display = 'none';
            const fallback = img.nextElementSibling;
            if (fallback && fallback.classList.contains('feedback-photo-fallback')) {
                fallback.style.display = 'flex';
            }
        }

        function toggleUpdateForm(feedbackId) {
            const form = document.getElementById('update-form-' + feedbackId);
            const updateBtn = document.querySelector('[onclick="toggleUpdateForm(' + feedbackId + ')"]');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
            updateBtn.style.display = form.style.display === 'none' ? 'inline-block' : 'none';
        }

        function validateFeedbackForm(form) {
            const name = form.querySelector('input[name="name"]').value.trim();
            const feedback = form.querySelector('textarea[name="feedback"]').value.trim();
            const rating = form.querySelector('input[name="rating"]:checked');
            const nameInput = form.querySelector('input[name="name"]');
            const feedbackInput = form.querySelector('textarea[name="feedback"]');
            let valid = true;

            if (!name) {
                nameInput.classList.add('error-border');
                valid = false;
            } else {
                nameInput.classList.remove('error-border');
            }

            if (!feedback) {
                feedbackInput.classList.add('error-border');
                valid = false;
            } else {
                feedbackInput.classList.remove('error-border');
            }

            if (!rating) {
                alert('Please select a rating.');
                valid = false;
            }

            if (!valid) {
                alert('Please fill in all required fields.');
            }

            return valid;
        }
    </script>
</head>
<body class="bg-gray-100">
    <!-- Navigation Bar -->
    <nav class="bg-pink-600 text-white p-4 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
                <div class="dropdown relative">
                    <a href="#" class="hover:text-pink-200">Activities</a>
                    <div class="dropdown-content">
                        <?php
                        $sql_activities = "SELECT o.id AS order_id, o.status, o.order_date 
                                           FROM orders o 
                                           WHERE o.user_id = ? 
                                           ORDER BY o.order_date DESC 
                                           LIMIT 5";
                        $stmt = $conn->prepare($sql_activities);
                        $stmt->bind_param("i", $user_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $activities = $result->fetch_all(MYSQLI_ASSOC);
                        $stmt->close();
                        ?>
                        <?php if (!empty($activities)): ?>
                            <?php foreach ($activities as $activity): ?>
                                <div class="activity-item">
                                    Order #<?php echo htmlspecialchars($activity['order_id']); ?> 
                                    <span class="font-semibold">
                                        <?php 
                                        if ($activity['status'] === 'pending') echo 'Placed';
                                        elseif ($activity['status'] === 'confirm') echo 'Confirmed';
                                        elseif ($activity['status'] === 'on_the_way') echo 'On the Way';
                                        elseif ($activity['status'] === 'complete') echo 'Delivered';
                                        else echo 'Pending';
                                        ?>
                                    </span> 
                                    on <?php echo htmlspecialchars($activity['order_date']); ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">No recent activities.</div>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mx-auto max-w-4xl mt-4 rounded">
            <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mx-auto max-w-4xl mt-4 rounded">
            <p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
            <?php unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <section class="container mx-auto py-10">
        <h2 class="text-2xl font-bold mb-6 text-center">Feedback</h2>
        <div class="max-w-4xl mx-auto">
            <!-- Submit Feedback Form -->
            <?php if (!empty($completed_orders)): ?>
                <div class="submit-form-card">
                    <h3 class="text-lg font-semibold mb-4">Share Your Feedback</h3>
                    <form action="submit_feedback.php" method="POST" enctype="multipart/form-data" class="space-y-4" onsubmit="return validateFeedbackForm(this);">
                        <div>
                            <label for="order_id" class="block text-sm font-medium text-gray-700">Select Order</label>
                            <select id="order_id" name="order_id" required class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600">
                                <option value="" disabled selected>Select an order</option>
                                <?php foreach ($completed_orders as $order): ?>
                                    <option value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                        Order #<?php echo htmlspecialchars($order['order_id']); ?> - <?php echo htmlspecialchars($order['order_date']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="name" class="block text-sm font-medium text-gray-700">Your Name</label>
                            <input type="text" id="name" name="name" required class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600">
                        </div>
                        <div>
                            <label for="rating" class="block text-sm font-medium text-gray-700">Rating</label>
                            <div class="star-rating mt-1">
                                <input type="radio" id="star5" name="rating" value="5" required><label for="star5">★</label>
                                <input type="radio" id="star4" name="rating" value="4"><label for="star4">★</label>
                                <input type="radio" id="star3" name="rating" value="3"><label for="star3">★</label>
                                <input type="radio" id="star2" name="rating" value="2"><label for="star2">★</label>
                                <input type="radio" id="star1" name="rating" value="1"><label for="star1">★</label>
                            </div>
                        </div>
                        <div>
                            <label for="feedback" class="block text-sm font-medium text-gray-700">Feedback</label>
                            <textarea id="feedback" name="feedback" required rows="4" class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600"></textarea>
                        </div>
                        <div>
                            <label for="photo" class="block text-sm font-medium text-gray-700">Photo (Optional)</label>
                            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/gif" class="mt-1 p-2 border rounded w-full">
                        </div>
                        <button type="submit" class="submit-btn"><i class="fas fa-paper-plane icon-text"></i> Submit Feedback</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="bg-white p-6 rounded-lg shadow text-center">
                    <p class="text-gray-600">No completed orders available for feedback.</p>
                </div>
            <?php endif; ?>

            <!-- Display Feedback -->
            <h3 class="text-lg font-semibold mb-4 mt-8">Your Feedback</h3>
            <?php if (!empty($feedbacks)): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <?php foreach ($feedbacks as $feedback): ?>
                        <div class="feedback-card">
                            <p class="font-semibold"><?php echo htmlspecialchars($feedback['name']); ?></p>
                            <p class="text-gray-600 text-sm mb-2">Order #<?php echo htmlspecialchars($feedback['order_id'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($feedback['created_at']); ?></p>
                            <div class="star-display mb-2">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <span class="<?php echo $i <= $feedback['rating'] ? 'text-yellow-500' : 'text-gray-300'; ?>">★</span>
                                <?php endfor; ?>
                            </div>
                            <p class="text-gray-700"><?php echo htmlspecialchars($feedback['feedback']); ?></p>
                            <?php if (!empty($feedback['photo'])): ?>
                                <img src="<?php echo htmlspecialchars($feedback['photo']); ?>" alt="Feedback Photo" class="feedback-photo" onerror="handleImageError(this)">
                                <div class="feedback-photo-fallback">No Image</div>
                            <?php endif; ?>

                            <!-- Update and Delete Buttons -->
                            <div class="action-buttons mt-4">
                                <button onclick="toggleUpdateForm(<?php echo $feedback['feedback_id']; ?>)" class="update-btn"><i class="fas fa-edit icon-text"></i> Update</button>
                                <form method="POST" action="" class="inline" onsubmit="return confirm('Are you sure you want to delete this feedback?');">
                                    <input type="hidden" name="feedback_id" value="<?php echo htmlspecialchars($feedback['feedback_id']); ?>">
                                    <button type="submit" name="delete_feedback" class="delete-btn"><i class="fas fa-trash icon-text"></i> Delete</button>
                                </form>
                            </div>

                            <!-- Update Form (Hidden by default) -->
                            <form id="update-form-<?php echo $feedback['feedback_id']; ?>" class="update-form mt-4" method="POST" action="" enctype="multipart/form-data" onsubmit="return validateFeedbackForm(this);">
                                <input type="hidden" name="feedback_id" value="<?php echo htmlspecialchars($feedback['feedback_id']); ?>">
                                <div class="mb-4">
                                    <label for="name-<?php echo $feedback['feedback_id']; ?>" class="block text-sm font-medium text-gray-700">Your Name</label>
                                    <input type="text" id="name-<?php echo $feedback['feedback_id']; ?>" name="name" value="<?php echo htmlspecialchars($feedback['name']); ?>" required class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600">
                                </div>
                                <div class="mb-4">
                                    <label for="rating-<?php echo $feedback['feedback_id']; ?>" class="block text-sm font-medium text-gray-700">Rating</label>
                                    <div class="star-rating mt-1">
                                        <input type="radio" id="star5-<?php echo $feedback['feedback_id']; ?>" name="rating" value="5" <?php echo $feedback['rating'] == 5 ? 'checked' : ''; ?> required><label for="star5-<?php echo $feedback['feedback_id']; ?>">★</label>
                                        <input type="radio" id="star4-<?php echo $feedback['feedback_id']; ?>" name="rating" value="4" <?php echo $feedback['rating'] == 4 ? 'checked' : ''; ?>><label for="star4-<?php echo $feedback['feedback_id']; ?>">★</label>
                                        <input type="radio" id="star3-<?php echo $feedback['feedback_id']; ?>" name="rating" value="3" <?php echo $feedback['rating'] == 3 ? 'checked' : ''; ?>><label for="star3-<?php echo $feedback['feedback_id']; ?>">★</label>
                                        <input type="radio" id="star2-<?php echo $feedback['feedback_id']; ?>" name="rating" value="2" <?php echo $feedback['rating'] == 2 ? 'checked' : ''; ?>><label for="star2-<?php echo $feedback['feedback_id']; ?>">★</label>
                                        <input type="radio" id="star1-<?php echo $feedback['feedback_id']; ?>" name="rating" value="1" <?php echo $feedback['rating'] == 1 ? 'checked' : ''; ?>><label for="star1-<?php echo $feedback['feedback_id']; ?>">★</label>
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <label for="feedback-<?php echo $feedback['feedback_id']; ?>" class="block text-sm font-medium text-gray-700">Feedback</label>
                                    <textarea id="feedback-<?php echo $feedback['feedback_id']; ?>" name="feedback" required rows="4" class="mt-1 p-2 border rounded w-full focus:outline-none focus:ring-2 focus:ring-pink-600"><?php echo htmlspecialchars($feedback['feedback']); ?></textarea>
                                </div>
                                <div class="mb-4">
                                    <label for="photo-<?php echo $feedback['feedback_id']; ?>" class="block text-sm font-medium text-gray-700">Photo (Optional)</label>
                                    <input type="file" id="photo-<?php echo $feedback['feedback_id']; ?>" name="photo" accept="image/jpeg,image/png,image/gif" class="mt-1 p-2 border rounded w-full">
                                    <?php if (!empty($feedback['photo'])): ?>
                                        <p class="text-gray-600 mt-1">Current Photo: <a href="<?php echo htmlspecialchars($feedback['photo']); ?>" target="_blank" class="text-pink-600 hover:underline">View</a></p>
                                    <?php endif; ?>
                                </div>
                                <div class="action-buttons">
                                    <button type="submit" name="update_feedback" class="update-btn"><i class="fas fa-edit icon-text"></i> Update Feedback</button>
                                    <button type="button" onclick="toggleUpdateForm(<?php echo $feedback['feedback_id']; ?>)" class="cancel-btn"><i class="fas fa-times icon-text"></i> Cancel</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="bg-white p-6 rounded-lg shadow text-center">
                    <p class="text-gray-600">No feedback available yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

</body>
</html>
<?php
$conn->close();
?>