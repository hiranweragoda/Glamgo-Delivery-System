<?php
session_start();
include 'db_connect.php';

// Check if user is logged in and has role 'admin'
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// Fetch admin name
$admin_id = (int)$_SESSION['user_id'];
$stmt = $conn->prepare("SELECT name FROM admins WHERE id = ?");
if ($stmt === false) {
    error_log("Failed to prepare admin query: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to prepare admin query: ' . $conn->error]);
    exit();
}
$stmt->bind_param("i", $admin_id);
if (!$stmt->execute()) {
    error_log("Failed to fetch admin: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch admin: ' . $stmt->error]);
    $stmt->close();
    exit();
}
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();
$admin_name = $admin['name'] ?? 'Admin';
$stmt->close();


$users_query = "SELECT DISTINCT u.id, u.name
                FROM users u
                INNER JOIN chat_messages cm ON (u.id = cm.sender_id AND cm.receiver_type = 'admin') OR (u.id = cm.receiver_id AND cm.sender_type = 'admin' AND cm.sender_id = ?)
                WHERE u.role = 'user'";

$stmt = $conn->prepare($users_query);
if ($stmt === false) {
    error_log("Failed to prepare users query: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to prepare users query: ' . $conn->error]);
    exit();
}
$stmt->bind_param("i", $admin_id);
if (!$stmt->execute()) {
    error_log("Failed to fetch users: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch users: ' . $conn->error]);
    $stmt->close();
    exit();
}
$users_result = $stmt->get_result();
$users = $users_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();


$pending_users = [];
if (!empty($users)) {
    $user_ids = array_column($users, 'id');
    $placeholders = implode(',', array_fill(0, count($user_ids), '?'));

    $pending_messages_query = "SELECT sender_id, COUNT(*) as message_count
                               FROM chat_messages
                               WHERE sender_id IN ($placeholders)
                               AND receiver_type = 'admin' AND seen = FALSE
                               GROUP BY sender_id";
    $stmt = $conn->prepare($pending_messages_query);
    if ($stmt === false) {
        error_log("Failed to prepare pending messages query: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Failed to prepare pending messages query: ' . $conn->error]);
        exit();
    }
    $types = str_repeat('i', count($user_ids));
    $stmt->bind_param($types, ...$user_ids);
    if (!$stmt->execute()) {
        error_log("Failed to fetch pending messages: " . $stmt->error);
        echo json_encode(['status' => 'error', 'message' => 'Failed to fetch pending messages: ' . $stmt->error]);
        $stmt->close();
        exit();
    }
    $pending_result = $stmt->get_result();
    while ($row = $pending_result->fetch_assoc()) {
        $pending_users[$row['sender_id']] = $row['message_count'];
    }
    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Chat - GlamGo Admin Dashboard</title>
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
        .action-button:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            transform: none;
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
        .chat-container {
            min-height: 200px;
            max-height: 70vh;
            overflow-y: auto;
            padding: 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        .message {
            max-width: 70%;
            margin-bottom: 1rem;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            font-size: 0.875rem;
        }
        .sent-message {
            background-color: #ec4899;
            color: white;
            margin-left: auto;
        }
        .received-message {
            background-color: #e0f7fa;
            color: #1f2937;
        }
        .message-time {
            font-size: 0.7rem;
            color: #6b7280;
            display: block;
            margin-top: 0.25rem;
        }
        .user-list {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            margin-bottom: 1rem;
        }
        .user-item {
            padding: 0.75rem 1rem;
            cursor: pointer;
            border-bottom: 1px solid #e5e7eb;
            transition: background-color 0.3s ease;
        }
        .user-item:last-child {
            border-bottom: none;
        }
        .user-item:hover {
            background-color: #f9fafb;
        }
        .user-item.selected {
            background-color: #ec4899;
            color: white;
        }
        .user-item.selected:hover {
            background-color: #d946ef;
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
            margin-left: 0.5rem;
        }
    </style>
</head>
<body>
    <nav class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 shadow-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="nav-title">GlamGo Admin Dashboard</div>
            <div class="flex space-x-6 items-center">
                <a href="admin.php" class="nav-link text-lg font-medium hover:text-pink-200">Back to Admin Panel</a>
                <a href="logout.php" class="nav-link text-lg font-medium hover:text-pink-200">Logout</a>
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12 px-4">
        <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center fade-in">Chat with Users</h2>
        <div class="bg-white p-8 rounded-lg card-shadow max-w-2xl mx-auto fade-in">
            <h3 class="text-2xl font-semibold text-gray-800 mb-6">Select a User to Chat</h3>
            <div class="user-list mb-4">
                <?php if (!empty($users)): ?>
                    <?php foreach ($users as $user): ?>
                        <div class="user-item" data-user-id="<?php echo htmlspecialchars($user['id']); ?>">
                            <?php echo htmlspecialchars($user['name']); ?>
                            <?php if (isset($pending_users[$user['id']])): ?>
                                <span class="new-message-indicator"><?php echo htmlspecialchars($pending_users[$user['id']]); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-gray-600 p-4 text-center">No users have initiated a chat yet.</p>
                <?php endif; ?>
            </div>
            <div class="chat-box">
                <div id="chatContainer" class="chat-container mb-4"></div>
                <div class="flex items-center">
                    <input type="text" id="messageInput" placeholder="Type your message..." class="flex-grow form-input rounded-r-none" disabled>
                    <button id="sendButton" class="action-button rounded-l-none disabled:bg-gray-400" disabled>Send</button>
                </div>
            </div>
        </div>
    </section>

    <script>
        let selectedUserId = null;
        const adminId = <?php echo $admin_id; ?>; // The currently logged-in admin's ID

        // Enable/disable input and button based on user selection
        function toggleInputState() {
            const messageInput = document.getElementById('messageInput');
            const sendButton = document.getElementById('sendButton');
            if (selectedUserId) {
                messageInput.disabled = false;
                sendButton.disabled = false;
            } else {
                messageInput.disabled = true;
                sendButton.disabled = true;
                document.getElementById('chatContainer').innerHTML = '<p class="text-gray-600 text-center">Select a user to start chatting.</p>';
            }
        }

        // Fetch messages for selected user
        function fetchMessages() {
            if (!selectedUserId) return;
            // Fetch messages where sender is selected user and receiver_type is 'admin' OR
            // sender is admin and receiver is selected user.
            fetch(`fetch_messages.php?user_id=${selectedUserId}&admin_id=${adminId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! Status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    const chatContainer = document.getElementById('chatContainer');
                    if (data.status === 'success') {
                        chatContainer.innerHTML = '';
                        if (data.messages.length === 0) {
                            chatContainer.innerHTML = '<p class="text-gray-600 text-center">No messages yet with this user.</p>';
                        } else {
                            data.messages.forEach(msg => {
                                const messageDiv = document.createElement('div');
                                // A message is "sent" from the perspective of the current admin if:
                                // 1. The sender is this admin AND the receiver is the selected user.
                                // A message is "received" by the admin if:
                                // 1. The sender is the selected user AND the receiver_type is 'admin' (user to support chat).
                                // 2. The sender is ANOTHER admin AND the receiver is the selected user (another admin's reply).
                                // This assumes all admins see the same user-to-support chat and admin replies.
                                const isSentByCurrentAdmin = (msg.sender_type === 'admin' && msg.sender_id == adminId);
                                messageDiv.className = `message ${isSentByCurrentAdmin ? 'sent-message' : 'received-message'}`;
                                messageDiv.innerHTML = `
                                    <p>${msg.message}</p>
                                    <span class="message-time">${new Date(msg.timestamp).toLocaleString()}</span>
                                `;
                                chatContainer.appendChild(messageDiv);
                            });
                            chatContainer.scrollTop = chatContainer.scrollHeight;
                        }

                        // Mark messages from the selected user to 'admin' (receiver_type) as seen by *this* admin.
                        // This will clear the indicator for this user for this admin.
                        fetch(`mark_messages_seen.php?user_id=${selectedUserId}&admin_id=${adminId}`, { method: 'POST' })
                            .then(response => response.json())
                            .then(data => {
                                if (data.status !== 'success') {
                                    console.warn('Failed to mark messages as seen:', data.message);
                                }
                                // Refresh pending users to update indicators after marking seen
                                fetchPendingUsers();
                            })
                            .catch(error => console.error('Error marking messages as seen:', error));
                    } else {
                        chatContainer.innerHTML = `<p class="text-red-600 text-center">Error: ${data.message || 'Failed to load messages.'}</p>`;
                    }
                })
                .catch(error => {
                    console.error('Fetch error:', error);
                    document.getElementById('chatContainer').innerHTML = '<p class="text-red-600 text-center">Error: Failed to load messages. Please try again.</p>';
                });
        }

        // Fetch pending users (for new message indicators)
        function fetchPendingUsers() {
            fetch(`fetch_pending_users.php?admin_id=${adminId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! Status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.status === 'success') {
                        document.querySelectorAll('.user-item').forEach(item => {
                            const userId = item.getAttribute('data-user-id');
                            let indicator = item.querySelector('.new-message-indicator');
                            if (indicator) indicator.remove(); // Remove old indicator

                            if (data.pending_users[userId]) {
                                const span = document.createElement('span');
                                span.className = 'new-message-indicator';
                                span.textContent = data.pending_users[userId];
                                item.appendChild(span);
                            }
                        });
                    }
                })
                .catch(error => console.error('Error fetching pending users:', error));
        }


        // Send message
        document.getElementById('sendButton').addEventListener('click', () => {
            const messageInput = document.getElementById('messageInput');
            const message = messageInput.value.trim();
            if (message && selectedUserId) {
                // Admin replies to a specific user. The receiver_id is the user's ID.
                fetch('send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `sender_id=${adminId}&receiver_id=${selectedUserId}&message=${encodeURIComponent(message)}&sender_name=<?php echo urlencode($admin_name); ?>`
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            messageInput.value = '';
                            fetchMessages(); // Refresh messages after sending
                        } else {
                            alert(`Failed to send message: ${data.message}`);
                        }
                    })
                    .catch(error => console.error('Error sending message:', error));
            }
        });

        // Handle user selection
        document.querySelectorAll('.user-item').forEach(item => {
            item.addEventListener('click', () => {
                document.querySelectorAll('.user-item').forEach(i => i.classList.remove('selected'));
                item.classList.add('selected');
                selectedUserId = item.getAttribute('data-user-id');
                toggleInputState();
                fetchMessages();
            });
        });

        // Allow sending message with Enter key
        document.getElementById('messageInput').addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                document.getElementById('sendButton').click();
            }
        });

        // Poll for new messages and pending users every 5 seconds
        setInterval(fetchMessages, 5000);
        setInterval(fetchPendingUsers, 5000);

        // Initial input state and pending user fetch
        toggleInputState();
        fetchPendingUsers();
    </script>
</body>
</html>
<?php
$conn->close();
?>