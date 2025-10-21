<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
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
          <?php while ($note = $notifications->fetch_assoc()): ?>
            <?php
              $targetUrl = '#';
              switch ($note['type']) {
                case 'pet':
                  $targetUrl = 'pets.php';
                  break;
                case 'appointment':
                  $targetUrl = 'appointments.php';
                  break;
                case 'settings':
                  $targetUrl = 'settings.php';
                  break;
                case 'vaccination':
                  $targetUrl = 'vaccinations.php';
                  break;
                case 'message':
                  $targetUrl = 'messages.php';
                  break;
                default:
                  $targetUrl = '#';
              }
            ?>
            <a href="<?php echo $targetUrl; ?>" class="list-group-item list-group-item-action d-flex align-items-start <?php echo $note['is_read'] ? '' : 'list-group-item-primary'; ?>">
              <div class="me-3">
                <?php if ($note['type'] === 'pet'): ?>
                  <i class="fas fa-paw text-primary"></i>
                <?php elseif ($note['type'] === 'appointment'): ?>
                  <i class="fas fa-calendar text-info"></i>
                <?php elseif ($note['type'] === 'settings'): ?>
                  <i class="fas fa-user-cog text-success"></i>
                <?php elseif ($note['type'] === 'vaccination'): ?>
                  <i class="fas fa-syringe text-warning"></i>
                <?php elseif ($note['type'] === 'message'): ?>
                  <i class="fas fa-envelope text-secondary"></i>
                <?php else: ?>
                  <i class="fas fa-info-circle text-muted"></i>
                <?php endif; ?>
              </div>
              <div class="flex-grow-1">
                <div class="fw-semibold"><?php echo htmlspecialchars($note['message']); ?></div>
                <small class="text-muted"><?php echo date('M d, Y H:i', strtotime($note['created_at'])); ?></small>
              </div>
              <?php if (!$note['is_read']): ?>
                <span class="badge bg-primary ms-2">New</span>
              <?php endif; ?>
            </a>
          <?php endwhile; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include '../views/handler.php'; ?>