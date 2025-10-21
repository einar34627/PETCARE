<?php
session_start();
require_once '../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    echo json_encode(['ok' => false, 'error' => 'unauthorized']);
    exit();
}

$staff_id = (int)$_SESSION['user_id'];
$notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;

if ($notification_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'invalid_notification_id']);
    exit();
}

try {
    // Mark as read for this user only
    $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notification_id, $staff_id);
    $stmt->execute();

    // Get updated unread count
    $countStmt = $conn->prepare("SELECT COUNT(*) AS unread_count FROM notifications WHERE user_id = ? AND is_read = FALSE");
    $countStmt->bind_param("i", $staff_id);
    $countStmt->execute();
    $unread_count = ($countStmt->get_result()->fetch_assoc()['unread_count']) ?? 0;

    echo json_encode(['ok' => true, 'unread_count' => (int)$unread_count]);
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'db_error']);
}