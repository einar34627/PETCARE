<?php
session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

// Check if notification_id is provided
if (!isset($_POST['notification_id'])) {
    echo json_encode(['success' => false, 'error' => 'Notification ID required']);
    exit();
}

$notification_id = intval($_POST['notification_id']);

// Validate notification_id
if ($notification_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid notification ID']);
    exit();
}

require_once '../config/database.php';

try {
    // Mark notification as read
    $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notification_id, $_SESSION['user_id']);
    $stmt->execute();
    
    if ($stmt->affected_rows > 0) {
        // Get updated unread count
        $count_stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = FALSE");
        $count_stmt->bind_param("i", $_SESSION['user_id']);
        $count_stmt->execute();
        $result = $count_stmt->get_result()->fetch_assoc();
        
        echo json_encode([
            'success' => true,
            'unread_count' => $result['unread_count']
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Notification not found or already read']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

$stmt->close();
$conn->close();
?>