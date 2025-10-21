<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
include 'header.php';

$stmt = $conn->prepare("SELECT notification_id, type, message, related_id, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$notifications = $stmt->get_result();
?>

<div class="container-fluid px-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="mt-4">All Notifications</h1>
  </div>

  <div class="card">
    <div class="card-body">
      <?php if ($notifications->num_rows === 0): ?>
        <p class="text-muted mb-0">You have no notifications.</p>
      <?php else: ?>
        <div class="list-group">
          <?php foreach ($notifications as $note): ?>
            <?php
              $iconClass = 'bi bi-bell';
              switch ($note['type']) {
                case 'pet': $iconClass = 'bi bi-shield-plus'; break;
                case 'appointment': $iconClass = 'bi bi-calendar-event'; break;
                case 'forum': $iconClass = 'bi bi-chat-dots'; break;
                case 'vaccination': $iconClass = 'bi bi-capsule'; break;
                case 'message': $iconClass = 'bi bi-envelope'; break;
                case 'settings': $iconClass = 'bi bi-gear'; break;
                default: $iconClass = 'bi bi-bell';
              }

              // Map type to URL
              $targetUrl = '#';
              $isSettingsByMessage = (stripos($note['message'], 'account information was updated by admin') !== false);
              switch ($note['type']) {
                case 'pet': $targetUrl = 'pets.php'; break;
                case 'appointment': $targetUrl = 'appointments.php'; break;
                case 'forum': $targetUrl = 'forum.php'; break;
                case 'vaccination': $targetUrl = 'vaccinations.php'; break;
                case 'message': $targetUrl = 'messages.php'; break;
                case 'settings': $targetUrl = 'settings.php'; break;
                default: $targetUrl = '#'; break;
              }
              // Ensure settings redirect for admin-updated account messages
              if ($isSettingsByMessage) {
                $targetUrl = 'settings.php';
              }
            ?>
            <a href="<?= htmlspecialchars($targetUrl) ?>" class="list-group-item list-group-item-action d-flex align-items-start <?= $note['is_read'] ? 'read' : 'unread' ?>">
              <div class="me-3">
                <i class="<?= $iconClass ?> fs-4"></i>
              </div>
              <div class="flex-grow-1">
                <div class="fw-bold mb-1"><?= htmlspecialchars($note['message']) ?></div>
                <small class="text-muted"><?= htmlspecialchars(date('M d, Y H:i', strtotime($note['created_at']))) ?></small>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include '../views/handler.php'; ?>