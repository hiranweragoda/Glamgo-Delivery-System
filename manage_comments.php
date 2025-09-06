<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Fetch products for comment management
// We'll also fetch the count of unseen comments for each product here
$products_query = "
    SELECT p.id, p.name,
           (SELECT COUNT(*) FROM product_comments pc WHERE pc.product_id = p.id AND pc.is_seen = 0 AND pc.admin_id IS NULL) AS unseen_comments_count
    FROM products p
    ORDER BY p.name ASC";
$products_result = $conn->query($products_query);
$products = $products_result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Product Comments - GlamGo Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f3f4f6;
        }
        .nav-gradient {
            background: linear-gradient(to right, #ec4899, #f472b6);
        }
        .nav-title {
            color: white;
            font-size: 1.875rem;
            font-weight: 700;
            letter-spacing: -0.025em;
        }
        .nav-link {
            transition: color 0.3s ease;
        }
        .nav-link:hover {
            color: #f472b6;
        }
        .card-shadow {
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .alert-success {
            background-color: #d1fae5;
            border-left: 4px solid #10b981;
            color: #065f46;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .alert-error {
            background-color: #fee2e2;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .action-button {
            background: linear-gradient(to right, #2563eb, #3b82f6);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            text-align: center;
            transition: background 0.3s ease, transform 0.3s ease;
        }
        .action-button:hover {
            background: linear-gradient(to right, #1d4ed8, #2563eb);
            transform: translateY(-2px);
        }
        .form-input {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-input:focus {
            outline: none;
            border-color: #ec4899;
            box-shadow: 0 0 0 3px rgba(236, 72, 153, 0.2);
        }
        .form-input:disabled {
            background-color: #f3f4f6;
            cursor: not-allowed;
        }
        .comment-container {
            max-height: 70vh;
            overflow-y: auto;
            padding: 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        .comment {
            margin-bottom: 1rem;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        .comment.reply {
            margin-left: 2rem;
            background: #e0f7fa;
        }
        .comment.admin-reply {
            background: #d1e7dd;
        }
        .comment p {
            margin: 0.25rem 0;
            font-size: 0.875rem;
            color: #1f2937;
        }
        .comment-form {
            margin-top: 1.5rem;
        }
        .comment-form textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            resize: vertical;
            font-size: 0.875rem;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .comment-form textarea:focus {
            outline: none;
            border-color: #ec4899;
            box-shadow: 0 0 0 3px rgba(236, 72, 153, 0.2);
        }
        .comment-photo {
            max-width: 100px;
            height: auto;
            border-radius: 8px;
            margin-top: 0.5rem;
        }
        .reply-button {
            color: #ec4899;
            font-size: 0.75rem;
            font-weight: 500;
            text-decoration: underline;
            margin-top: 0.5rem;
            display: inline-block;
            cursor: pointer;
            transition: color 0.3s ease;
        }
        .reply-button:hover {
            color: #db2777;
        }
        .notification-badge {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            background-color: #ef4444; /* Red color for notification */
            color: white;
            font-size: 0.75rem;
            font-weight: bold;
            border-radius: 9999px; /* Pill shape */
            padding: 0.25rem 0.5rem;
            margin-left: 0.5rem;
            min-width: 1.5rem; /* Ensure minimum width for single digits */
            height: 1.5rem; /* Ensure consistent height */
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            animation: bounce 0.6s infinite alternate; /* Simple bounce animation */
        }
        @keyframes bounce {
            0% { transform: translateY(0); }
            100% { transform: translateY(-3px); }
        }
        .unseen-comment-highlight {
            background-color: #fff9c4; /* Light yellow for unseen comments */
            border: 1px solid #ffeb3b;
        }
    </style>
</head>
<body>
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Admin Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="admin.php" class="nav-link text-lg font-medium hover:text-pink-200">Home</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Manage Product Comments</h2>
        <div class="bg-white p-8 rounded-lg card-shadow max-w-2xl mx-auto fade-in">
            <div class="mb-4">
                <label for="productSelect" class="block text-sm font-medium text-gray-700 mb-1">Select Product:</label>
                <select id="productSelect" class="form-input" onchange="loadComments(true)"> <option value="">Select a product...</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?php echo htmlspecialchars($product['id']); ?>">
                            <?php echo htmlspecialchars($product['name']); ?>
                            <?php if ($product['unseen_comments_count'] > 0): ?>
                                <span id="badge-<?php echo htmlspecialchars($product['id']); ?>" class="notification-badge">
                                    <?php echo htmlspecialchars($product['unseen_comments_count']); ?>
                                </span>
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="commentsList" class="comment-container"></div>
            <form id="replyForm" class="comment-form" enctype="multipart/form-data">
                <input type="hidden" id="replyProductId" name="product_id">
                <input type="hidden" id="parentCommentId" name="parent_comment_id">
                <textarea id="replyText" name="comment" class="form-input" placeholder="Type a reply..." required></textarea>
                <input type="file" id="replyPhoto" name="photo" accept="image/jpeg,image/png,image/gif" class="form-input mt-2">
                <button type="submit" class="action-button mt-2">Reply</button>
            </form>
        </div>
    </section>

    <script>
        // Store initial product data including unseen counts
        const initialProducts = <?php echo json_encode($products); ?>;
        const productUnseenCounts = new Map(initialProducts.map(p => [p.id, p.unseen_comments_count]));

        function updateProductSelectBadges() {
            const productSelect = document.getElementById('productSelect');
            productSelect.querySelectorAll('.notification-badge').forEach(badge => badge.remove());

            productUnseenCounts.forEach((count, productId) => {
                if (count > 0) {
                    const option = productSelect.querySelector(`option[value="${productId}"]`);
                    if (option) {
                        const badge = document.createElement('span');
                        badge.id = `badge-${productId}`;
                        badge.className = 'notification-badge';
                        badge.textContent = count;
                        option.appendChild(badge);
                    }
                }
            });
        }

        function loadComments(markAsSeen = false) {
            const productId = document.getElementById('productSelect').value;
            document.getElementById('replyProductId').value = productId;
            if (!productId) {
                document.getElementById('commentsList').innerHTML = '<p class="text-center text-gray-500">Please select a product to view comments.</p>';
                return;
            }

            // Append mark_as_seen parameter if requested
            const url = `fetch_comments.php?product_id=${productId}${markAsSeen ? '&mark_as_seen=true' : ''}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    const commentsList = document.getElementById('commentsList');
                    commentsList.innerHTML = '';
                    if (data.status === 'success' && Array.isArray(data.data)) {
                        const commentsMap = new Map();
                        data.data.forEach(comment => {
                            if (!commentsMap.has(comment.id)) {
                                commentsMap.set(comment.id, { ...comment, replies: [] });
                            }
                            if (comment.parent_comment_id) {
                                if (!commentsMap.has(comment.parent_comment_id)) {
                                    // This can happen if a reply exists but the parent was deleted, or parent is an admin reply
                                    // For now, we'll just skip orphaned replies.
                                    // A more robust system would fetch the parent or display them as top-level if parent is missing.
                                    console.warn(`Orphaned reply found: Comment ID ${comment.id} with parent_comment_id ${comment.parent_comment_id}`);
                                    return;
                                }
                                commentsMap.get(comment.parent_comment_id).replies.push(comment);
                            }
                        });

                        let hasUnseenComments = false;

                        commentsMap.forEach((comment, id) => {
                            // Only process top-level comments and their replies here.
                            // The commentsMap now correctly organizes replies under their parents.
                            if (!comment.parent_comment_id) {
                                const commentDiv = document.createElement('div');
                                // Add highlight class if it's an unseen user comment
                                if (comment.user_id && !comment.admin_id && comment.is_seen == 0) { // is_seen is 0 (false)
                                    commentDiv.className = `comment unseen-comment-highlight`;
                                    hasUnseenComments = true;
                                } else {
                                    commentDiv.className = `comment ${comment.admin_id ? 'admin-reply' : ''}`;
                                }

                                commentDiv.innerHTML = `
                                    <p><strong>${comment.commenter_name}</strong> (${comment.created_at})</p>
                                    <p>${comment.comment}</p>
                                    ${comment.photo ? `<img src="${comment.photo}" alt="Comment Photo" class="comment-photo">` : ''}
                                `;

                                if (comment.replies.length > 0) {
                                    const repliesDiv = document.createElement('div');
                                    comment.replies.forEach(reply => {
                                        const replyDiv = document.createElement('div');
                                        // Replies can also be marked as unseen if they are user replies to admin comments
                                        // or if they are just new user replies in general
                                        if (reply.user_id && !reply.admin_id && reply.is_seen == 0) {
                                             replyDiv.className = `comment reply unseen-comment-highlight`;
                                             hasUnseenComments = true;
                                        } else {
                                            replyDiv.className = `comment reply ${reply.admin_id ? 'admin-reply' : ''}`;
                                        }

                                        replyDiv.innerHTML = `
                                            <p><strong>${reply.commenter_name}</strong> (${reply.created_at})</p>
                                            <p>${reply.comment}</p>
                                            ${reply.photo ? `<img src="${reply.photo}" alt="Reply Photo" class="comment-photo">` : ''}
                                        `;
                                        repliesDiv.appendChild(replyDiv);
                                    });
                                    commentDiv.appendChild(repliesDiv);
                                }

                                const replyButton = document.createElement('button');
                                replyButton.textContent = 'Reply';
                                replyButton.className = 'reply-button';
                                replyButton.onclick = () => {
                                    document.getElementById('parentCommentId').value = comment.id;
                                    document.getElementById('replyText').focus();
                                };
                                commentDiv.appendChild(replyButton);
                                commentsList.appendChild(commentDiv);
                            }
                        });

                        commentsList.scrollTop = commentsList.scrollHeight;

                        // After loading comments, if we marked them as seen, update the badge immediately
                        if (markAsSeen) {
                            productUnseenCounts.set(parseInt(productId), 0);
                            updateProductSelectBadges();
                        }

                        // If no comments found, display a message
                        if (data.data.length === 0) {
                            commentsList.innerHTML = '<p class="text-center text-gray-500">No comments found for this product.</p>';
                        }

                    } else if (data.status === 'error') {
                        commentsList.innerHTML = `<p class="text-center text-red-500">Error: ${data.message}</p>`;
                    } else {
                         commentsList.innerHTML = '<p class="text-center text-gray-500">No comments found for this product.</p>';
                    }
                })
                .catch(error => {
                    console.error('Error fetching comments:', error);
                    document.getElementById('commentsList').innerHTML = `<p class="text-center text-red-500">Error loading comments: ${error.message}</p>`;
                });
        }

        document.getElementById('replyForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);

            // Add admin_id to the formData
            // Make sure your submit_reply.php handles 'admin_id' instead of 'user_id' for admin replies
            formData.append('admin_id', '<?php echo $_SESSION['user_id']; ?>'); // Assuming $_SESSION['user_id'] holds the admin's ID
            formData.delete('user_id'); // Remove user_id if it was mistakenly added

            fetch('submit_reply.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('replyText').value = '';
                    document.getElementById('replyPhoto').value = '';
                    document.getElementById('parentCommentId').value = '';
                    loadComments(true); // Load comments and mark them as seen
                } else {
                    alert('Failed to post reply: ' + data.error);
                }
            })
            .catch(error => console.error('Error:', error));
        });

        // Function to check for new comments and update badges without loading all comments
        function checkNewComments() {
            fetch('check_unseen_comments.php') // New endpoint for checking unseen comments
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        data.unseen_counts.forEach(item => {
                            // Update the global map
                            productUnseenCounts.set(parseInt(item.product_id), parseInt(item.unseen_count));
                        });
                        updateProductSelectBadges(); // Re-render badges based on updated map
                    }
                })
                .catch(error => console.error('Error checking for new comments:', error));
        }

        // Initial load of comments if a product is pre-selected (though not in this current setup)
        // loadComments(); // This is typically called only when a product is selected.

        // Initial update of badges on page load
        document.addEventListener('DOMContentLoaded', updateProductSelectBadges);

        // Periodically check for new comments every 5 seconds (5000 milliseconds)
        setInterval(checkNewComments, 5000);
    </script>
</body>
</html>
<?php
$conn->close();
?>