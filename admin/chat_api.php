<?php
session_start();
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') exit;

$admin_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

if ($action === 'users') {
    // Contacts list for sidebar: only staff accounts (no users, no admins)
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $sql = "SELECT user_id, username, last_active FROM users WHERE role = 'staff'";
    if ($search !== '') $sql .= " AND username LIKE ?";
    $sql .= " ORDER BY username ASC";
    $stmt = $conn->prepare($sql);
    if ($search !== '') {
        $like = "%$search%";
        $stmt->bind_param("s", $like);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $now = time();
    $users = [];
    while ($u = $res->fetch_assoc()) {
        $active = ($u['last_active'] && ($now-strtotime($u['last_active'])<=1)) ? 'Online' : 'Offline'; // 1 second window for demo
        $users[] = [
            'user_id' => $u['user_id'],
            'username' => $u['username'],
            'active' => $active
        ];
    }
    echo json_encode($users);
    exit;
}

if ($action === 'chat') {
    // Chat history (admin and selected user)
    $user_id = intval($_GET['user_id'] ?? 0);
    $stmt = $conn->prepare("SELECT id, sender_id, message, timestamp FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) ORDER BY timestamp ASC");
    $stmt->bind_param("iiii", $admin_id, $user_id, $user_id, $admin_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $msgs = [];
    while ($msg = $res->fetch_assoc()) {
        $msgs[] = [
            'id' => $msg['id'],
            'sender_id' => $msg['sender_id'],
            'message' => $msg['message'],
            'timestamp' => date('g:i A', strtotime($msg['timestamp']))
        ];
    }
    echo json_encode($msgs);
    exit;
}

if ($action === 'send') {
    // Send message (admin to user)
    $user_id = intval($_POST['user_id'] ?? 0);
    $msg = trim($_POST['message'] ?? '');
    if ($msg !== '' && $user_id > 0) {
        // Update admin last_active
        $stmt = $conn->prepare("UPDATE users SET last_active=NOW() WHERE user_id=?");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();

        // Insert message
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, timestamp) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iis", $admin_id, $user_id, $msg);
        $stmt->execute();
        // Create notification for user recipient
        try {
            $message_id = $stmt->insert_id ? $stmt->insert_id : $conn->insert_id;
            $senderName = isset($_SESSION['username']) ? $_SESSION['username'] : 'Admin';
            $note = "New message from $senderName";
            createUserNotification($conn, $user_id, 'message', $note, $message_id);
        } catch (Exception $e) {
            // Ignore notification errors
        }
        echo json_encode(['success'=>true]);
    } else {
        echo json_encode(['success'=>false]);
    }
    exit;
}

if ($action === 'delete') {
    // Unsend/Delete message (only admin's sent messages)
    $msg_id = intval($_POST['msg_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM messages WHERE id = ? AND sender_id = ?");
    $stmt->bind_param("ii", $msg_id, $admin_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        echo json_encode(['success'=>true]);
    } else {
        echo json_encode(['success'=>false]);
    }
    exit;
}

// fallback
echo json_encode(['error'=>'Invalid action']);