<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

// Create notifications table if it doesn't exist
$create_notifications_table = "
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    type ENUM('pet', 'appointment', 'forum', 'vaccination', 'message') NOT NULL,
    message TEXT NOT NULL,
    related_id INT,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
)";
$conn->query($create_notifications_table);

// Add test notifications
if (isset($_POST['add_test_notifications'])) {
    $test_notifications = [
        ['type' => 'pet', 'message' => 'test_user added new pet: Fluffy', 'related_id' => 1],
        ['type' => 'appointment', 'message' => 'test_user scheduled appointment for Max on Dec 15, 2025', 'related_id' => 1],
        ['type' => 'forum', 'message' => 'test_user created a new forum post: Best pet food recommendations', 'related_id' => 1]
    ];
    
    foreach ($test_notifications as $test) {
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, related_id) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("issi", $_SESSION['user_id'], $test['type'], $test['message'], $test['related_id']);
        $stmt->execute();
    }
    
    $success = "Test notifications added successfully!";
}

// Fetch notifications
$stmt = $conn->prepare("
    SELECT notification_id, type, message, related_id, is_read, created_at 
    FROM notifications 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$notifications_result = $stmt->get_result();

$notifications = [];
$unread_count = 0;

while ($row = $notifications_result->fetch_assoc()) {
    $notifications[] = [
        'id' => $row['notification_id'],
        'type' => $row['type'],
        'message' => $row['message'],
        'related_id' => $row['related_id'],
        'is_read' => $row['is_read'],
        'time' => date('M d, Y H:i', strtotime($row['created_at']))
    ];
    
    if (!$row['is_read']) {
        $unread_count++;
    }
}

include 'header.php';
?>

<div class="container-fluid px-4">
    <h1 class="mt-4">Test Notifications</h1>
    
    <?php if (isset($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Add Test Notifications</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <button type="submit" name="add_test_notifications" class="btn btn-primary">
                            Add Test Notifications
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Notification Stats</h5>
                </div>
                <div class="card-body">
                    <p>Total notifications: <?php echo count($notifications); ?></p>
                    <p>Unread notifications: <?php echo $unread_count; ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <div class="card mt-4">
        <div class="card-header">
            <h5>All Notifications</h5>
        </div>
        <div class="card-body">
            <?php if (empty($notifications)): ?>
                <p class="text-muted">No notifications found.</p>
            <?php else: ?>
                <div class="list-group">
                    <?php foreach ($notifications as $note): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <strong><?php echo htmlspecialchars($note['message']); ?></strong>
                                <br>
                                <small class="text-muted"><?php echo $note['time']; ?> (<?php echo $note['type']; ?>)</small>
                            </div>
                            <div>
                                <?php if (!$note['is_read']): ?>
                                    <span class="badge bg-primary">Unread</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Read</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
