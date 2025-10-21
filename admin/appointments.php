<?php
session_start();
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$showUpdateToast = false;
$showDeleteToast = false;

if (isset($_POST['update_status'])) {
    $appointment_id = $_POST['appointment_id'];
    $status = $_POST['status'];
    $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE appointment_id = ?");
    $stmt->bind_param("si", $status, $appointment_id);
    if ($stmt->execute()) {
        $showUpdateToast = true;
        // Create notification for the appointment owner about status change
        try {
            $infoStmt = $conn->prepare("SELECT a.user_id, a.appointment_date, p.name as pet_name FROM appointments a JOIN pets p ON a.pet_id = p.pet_id WHERE a.appointment_id = ?");
            $infoStmt->bind_param("i", $appointment_id);
            $infoStmt->execute();
            $info = $infoStmt->get_result()->fetch_assoc();
            if ($info && in_array($status, ['completed','cancelled'])) {
                notifyAppointmentStatusToUser($conn, $info['user_id'], $info['pet_name'], $info['appointment_date'], $status, $appointment_id);
            }
        } catch (Exception $e) {
            // Silently ignore notification errors to not block status update
        }
    }
}

if (isset($_POST['delete_appointment'])) {
    $appointment_id = $_POST['appointment_id'];
    $stmt = $conn->prepare("DELETE FROM appointments WHERE appointment_id = ?");
    $stmt->bind_param("i", $appointment_id);
    if ($stmt->execute()) {
        $showDeleteToast = true;
    }
}

include 'header.php';

$stmt = $conn->prepare("
    SELECT a.*, p.name as pet_name, u.username as owner_name 
    FROM appointments a 
    JOIN pets p ON a.pet_id = p.pet_id 
    JOIN users u ON a.user_id = u.user_id 
    ORDER BY a.appointment_date DESC
");
$stmt->execute();
$appointments = $stmt->get_result();
?>

<style>
    .appointment-table {
        background: white;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .status-badge {
        padding: 8px 12px;
        border-radius: 8px;
    }
    .action-buttons .btn {
        padding: 5px 10px;
        margin: 0 2px;
    }
    .modal-content {
        border-radius: 15px;
        border: none;
    }
    .modal-header {
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
        border-radius: 15px 15px 0 0;
    }
    .toast-success {
        background: #198754;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-danger {
        background: #dc3545;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-info {
        background: #0d6efd;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-body i {
        font-size: 1.3rem;
        vertical-align: middle;
    }
</style>

<div class="container-fluid px-4">
    <h1 class="mt-4">Appointment Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage Pet Appointments</li>
    </ol>

    <div class="card mb-4 appointment-table">
        <div class="card-header">
            <i class="fas fa-calendar me-1"></i>
            Appointments List
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Pet Name</th>
                            <th>Owner</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Notes</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($appointment = $appointments->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo date('M d, Y h:i A', strtotime($appointment['appointment_date'])); ?></td>
                            <td><?php echo htmlspecialchars($appointment['pet_name']); ?></td>
                            <td><?php echo htmlspecialchars($appointment['owner_name']); ?></td>
                            <td>
                                <span class="badge bg-primary">
                                    <?php echo ucfirst($appointment['appointment_type']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge status-badge bg-<?php 
                                    echo $appointment['status'] === 'completed' ? 'success' : 
                                        ($appointment['status'] === 'cancelled' ? 'danger' : 'warning'); 
                                ?>">
                                    <?php echo ucfirst($appointment['status']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($appointment['notes'] ?? 'No notes'); ?></td>
                            <td class="action-buttons">
                                <button class="btn btn-warning btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#statusModal<?php echo $appointment['appointment_id']; ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModal<?php echo $appointment['appointment_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>

                        <div class="modal fade" id="statusModal<?php echo $appointment['appointment_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Update Appointment Status</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="appointment_id" 
                                                   value="<?php echo $appointment['appointment_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Status</label>
                                                <select class="form-select" name="status" required>
                                                    <option value="scheduled" <?php echo $appointment['status'] === 'scheduled' ? 'selected' : ''; ?>>
                                                        Scheduled
                                                    </option>
                                                    <option value="completed" <?php echo $appointment['status'] === 'completed' ? 'selected' : ''; ?>>
                                                        Completed
                                                    </option>
                                                    <option value="cancelled" <?php echo $appointment['status'] === 'cancelled' ? 'selected' : ''; ?>>
                                                        Cancelled
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="update_status" class="btn btn-primary">Update Status</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModal<?php echo $appointment['appointment_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete Appointment</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete this appointment?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="appointment_id" 
                                                   value="<?php echo $appointment['appointment_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_appointment" class="btn btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap Toasts -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 1200;">
    <div id="successUpdateToast" class="toast toast-success align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-check-circle me-2"></i>
                Appointment status updated!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successDeleteToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-trash-alt me-2"></i>
                Appointment successfully deleted!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    <?php if ($showUpdateToast): ?>
        var toastElem = document.getElementById('successUpdateToast');
        if (toastElem) {
            var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
            toast.show();
        }
        <?php
        // Hide the modal if open
        foreach ($appointments as $appointment) {
            echo "var statusModal = document.getElementById('statusModal{$appointment['appointment_id']}');";
            echo "if (statusModal) {";
            echo "var modalInstance = bootstrap.Modal.getInstance(statusModal);";
            echo "if (modalInstance) modalInstance.hide();";
            echo "}";
        }
        ?>
    <?php endif; ?>
    <?php if ($showDeleteToast): ?>
        var toastElem2 = document.getElementById('successDeleteToast');
        if (toastElem2) {
            var toast2 = new bootstrap.Toast(toastElem2, { delay: 3500 });
            toast2.show();
        }
        <?php
        // Hide all delete modals if open
        foreach ($appointments as $appointment) {
            echo "var deleteModal = document.getElementById('deleteModal{$appointment['appointment_id']}');";
            echo "if (deleteModal) {";
            echo "var modalInstance2 = bootstrap.Modal.getInstance(deleteModal);";
            echo "if (modalInstance2) modalInstance2.hide();";
            echo "}";
        }
        ?>
    <?php endif; ?>
});
</script>

<?php include '../views/handler.php'; ?>