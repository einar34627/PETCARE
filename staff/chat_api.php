<?php
session_start();
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

// Staff chat endpoint: Only allow staff to chat with admin(s) and see admin(s) in sidebar
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') exit;

$staff_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. List only admin(s) in sidebar for staff
if ($action === 'users') {
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $sql = "SELECT user_id, username, last_active FROM users WHERE role = 'admin'";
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
    $admins = [];
    while ($u = $res->fetch_assoc()) {
        $active = ($u['last_active'] && ($now - strtotime($u['last_active']) <= 60)) ? 'Online' : 'Offline';
        $admins[] = [
            'user_id' => $u['user_id'],
            'username' => $u['username'],
            'active' => $active
        ];
    }
    echo json_encode($admins);
    exit;
}

// 2. Chat history: Only between logged-in staff and selected admin
if ($action === 'chat') {
    $admin_id = intval($_GET['user_id'] ?? 0);
    $stmt = $conn->prepare("SELECT id, sender_id, message, timestamp FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) ORDER BY timestamp ASC");
    $stmt->bind_param("iiii", $staff_id, $admin_id, $admin_id, $staff_id);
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

// 3. Send message: Only to admin
if ($action === 'send') {
    $admin_id = intval($_POST['user_id'] ?? 0);
    $msg = trim($_POST['message'] ?? '');
    if ($msg !== '' && $admin_id > 0) {
        // Update staff's last_active on send
        $stmt = $conn->prepare("UPDATE users SET last_active=NOW() WHERE user_id=?");
        $stmt->bind_param("i", $staff_id);
        $stmt->execute();

        // Insert message
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, timestamp) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iis", $staff_id, $admin_id, $msg);
        $stmt->execute();
        // Create notification for admin recipient
        try {
            $message_id = $stmt->insert_id ? $stmt->insert_id : $conn->insert_id;
            $senderName = isset($_SESSION['username']) ? $_SESSION['username'] : 'Staff';
            $note = "New message from $senderName";
            createUserNotification($conn, $admin_id, 'message', $note, $message_id);
        } catch (Exception $e) {
            // Ignore notification errors
        }
        echo json_encode(['success'=>true]);
    } else {
        echo json_encode(['success'=>false]);
    }
    exit;
}

// 4. Unsend/Delete message: Only staff's own sent messages
if ($action === 'delete') {
    $msg_id = intval($_POST['msg_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM messages WHERE id = ? AND sender_id = ?");
    $stmt->bind_param("ii", $msg_id, $staff_id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        echo json_encode(['success'=>true]);
    } else {
        echo json_encode(['success'=>false]);
    }
    exit;
}

echo json_encode(['error'=>'Invalid action']);