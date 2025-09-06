<?php
session_start();
include 'db_connect.php';

// Check if user is logged in and has role 'user'
if (!isset($_SESSION['role']) || !isset($_SESSION['user_id']) || $_SESSION['role'] != 'user') {
    error_log("Invalid session: user_id=" . ($_SESSION['user_id'] ?? 'unset') . ", role=" . ($_SESSION['role'] ?? 'unset'));
    header("Location: login.php");
    exit();
}

// Fetch user name
$user_id = (int)$_SESSION['user_id'];
$stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
if ($stmt === false) {
    error_log("Failed to prepare user query: " . $conn->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to prepare user query: ' . $conn->error]);
    exit();
}
$stmt->bind_param("i", $user_id);
if (!$stmt->execute()) {
    error_log("Failed to fetch user: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch user: ' . $stmt->error]);
    $stmt->close();
    exit();
}
$user_result = $stmt->get_result();
if ($user_result->num_rows === 0) {
    error_log("User not found: user_id=$user_id");
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
    $stmt->close();
    exit();
}
$user = $user_result->fetch_assoc();
$user_name = $user['name'] ?? 'User';
$stmt->close();

// For users, they will always chat with the "admin support" channel.
// We'll use receiver_id = 0 to signify messages from users to "all admins".
$admin_support_receiver_id = 0; // This is the ID users will send messages to

// Admins list is no longer needed on the user side for sending messages to 'all admins'
// If you want to still display a list of admins but messages go to a central support, that's a different UX.
// For now, let's simplify and assume the user is just chatting with "Support".

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Chat - GlamGo</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .nav-gradient {
            background: linear-gradient(90deg, #ec4899, #f472b6);
        }
        .chat-container {
            min-height: 200px;
            max-height: 70vh;
            overflow-y: auto;
            padding: 10px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #f9fafb;
        }
        .message {
            max-width: 70%;
            margin-bottom: 10px;
            padding: 8px 12px;
            border-radius: 8px;
        }
        .sent-message {
            background-color: #ec4899;
            color: white;
            margin-left: auto;
        }
        .received-message {
            background-color: #e0f7fa;
        }
        .message-time {
            font-size: 0.7em;
            color: #666;
        }
        .card-shadow {
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1), 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        @keyframes fadeIn {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .chat-box input[type="text"] {
            pointer-events: auto;
            cursor: text;
            outline: none;
        }
        .chat-box input[type="text"]:disabled {
            background-color: #f0f0f0;
            cursor: not-allowed;
        }
    </style>
</head>
<body class="bg-gray-50 font-sans">
   <nav class="bg-pink-600 text-white p-4 sticky top-0 z-10">
        <div class="container mx-auto flex justify-between items-center">
            <div class="text-2xl font-bold">GlamGo</div>
            <div class="flex space-x-4 items-center">
                <a href="user_home_pg.php" class="hover:text-pink-200">Home</a>
               
              
                <a href="logout.php" class="hover:text-pink-200">Logout</a>
                
              
                
            </div>
        </div>
    </nav>

    <section class="container mx-auto py-12">
        <h2 class="text-2xl font-bold mb-6 text-center fade-in">Chat with Admin Support</h2>
        <div class="bg-white p-8 rounded-lg card-shadow max-w-2xl mx-auto fade-in">
            <div class="chat-box">
                <div id="chatContainer" class="chat-container mb-4">
                    <p class="text-gray-600 text-center">Loading messages...</p>
                </div>
                <div class="flex items-center">
                    <input type="text" id="messageInput" placeholder="Type your message..." class="flex-grow p-2 border rounded-l-lg focus:outline-none">
                    <button id="sendButton" class="bg-pink-600 text-white p-2 rounded-r-lg hover:bg-pink-700">Send</button>
                </div>
            </div>
        </div>
    </section>

    <script>
        const adminSupportReceiverId = 0; // Special ID for "all admins" messages

        // Fetch messages for the user's chat with admin support
        function fetchMessages() {
            fetch(`fetch_messages.php?user_id=<?php echo $user_id; ?>&admin_id=${adminSupportReceiverId}`)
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
                            chatContainer.innerHTML = '<p class="text-gray-600 text-center">No messages yet. Send a message to start the conversation.</p>';
                        } else {
                            data.messages.forEach(msg => {
                                const messageDiv = document.createElement('div');
                                // Determine if the message was sent by the current user or received from an admin
                                messageDiv.className = `message ${msg.sender_type === 'user' && msg.sender_id == <?php echo $user_id; ?> ? 'sent-message' : 'received-message'}`;
                                messageDiv.innerHTML = `
                                    <p>${msg.message}</p>
                                    <span class="message-time">${new Date(msg.timestamp).toLocaleString()}</span>
                                `;
                                chatContainer.appendChild(messageDiv);
                            });
                            chatContainer.scrollTop = chatContainer.scrollHeight;
                        }

                        // Mark messages from admins to this user as seen
                        // This applies to messages where receiver_id is the user's ID and sender_type is 'admin'
                        fetch(`mark_messages_seen.php?user_id=<?php echo $user_id; ?>&admin_id=${adminSupportReceiverId}`, { method: 'POST' })
                            .then(response => response.json())
                            .then(data => {
                                if (data.status !== 'success') {
                                    console.warn('Failed to mark messages as seen:', data.message);
                                }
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

        // Send message
        document.getElementById('sendButton').addEventListener('click', () => {
            const messageInput = document.getElementById('messageInput');
            const message = messageInput.value.trim();
            if (message) {
                fetch('send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `sender_id=<?php echo $user_id; ?>&receiver_id=${adminSupportReceiverId}&message=${encodeURIComponent(message)}&sender_name=<?php echo urlencode($user_name); ?>`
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

        // Allow sending message with Enter key
        document.getElementById('messageInput').addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                document.getElementById('sendButton').click();
            }
        });

        // Poll for new messages every 5 seconds
        setInterval(fetchMessages, 5000);

        // Initial fetch
        fetchMessages();
    </script>
</body>
</html>
<?php
$conn->close();
?>