<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
include 'header.php';

$stmt = $conn->prepare("
    SELECT r.*, p.name as pet_name 
    FROM reminders r 
    LEFT JOIN pets p ON r.pet_id = p.pet_id 
    WHERE (r.user_id = ? OR r.user_id IN (SELECT user_id FROM users WHERE role = 'admin'))
    AND r.status = 'active'
    ORDER BY r.reminder_date ASC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$reminders = $stmt->get_result();
?>

<style>
    .reminder-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s;
    }
    .reminder-card:hover {
        transform: translateY(-5px);
    }
    .reminder-icon {
        font-size: 2rem;
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        color: white;
    }
    .recurring-badge {
        position: absolute;
        top: 10px;
        right: 10px;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Reminders</h1>
    </div>

    <div class="row g-4">
        <?php while ($reminder = $reminders->fetch_assoc()): ?>
            <div class="col-xl-4 col-md-6">
                <div class="reminder-card card">
                    <?php if ($reminder['is_recurring']): ?>
                        <div class="recurring-badge">
                            <span class="badge bg-info">
                                <i class="fas fa-sync-alt me-1"></i>Recurring
                            </span>
                        </div>
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="reminder-icon me-3" style="background: #4e73df">
                                <i class="fas fa-bell"></i>
                            </div>
                            <div>
                                <h5 class="card-title mb-1"><?php echo htmlspecialchars($reminder['reminder_type']); ?></h5>
                                <p class="text-muted mb-0">
                                    <?php echo $reminder['pet_name'] ? 'For ' . htmlspecialchars($reminder['pet_name']) : 'General Reminder'; ?>
                                </p>
                            </div>
                        </div>
                        <div class="mb-3">
                            <p class="mb-1"><strong>Date & Time:</strong></p>
                            <p class="text-muted"><?php echo date('M d, Y h:i A', strtotime($reminder['reminder_date'])); ?></p>
                        </div>
                        <div class="mb-3">
                            <p class="mb-1"><strong>Description:</strong></p>
                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($reminder['description'])); ?></p>
                        </div>
                        <?php if ($reminder['is_recurring']): ?>
                            <div class="mb-3">
                                <p class="mb-1"><strong>Recurring Interval:</strong></p>
                                <p class="text-muted"><?php echo htmlspecialchars($reminder['recurring_interval']); ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="text-end">
                            <span class="badge bg-primary">Active</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
