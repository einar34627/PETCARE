<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
require_once '../includes/notification_helper.php';
// Move header include below POST handling so toast can render immediately

if (isset($_POST['add_appointment'])) {
    $pet_id = $_POST['pet_id'];
    $appointment_type = $_POST['appointment_type'];
    $appointment_date = $_POST['appointment_date'];
    $notes = trim($_POST['notes']);
    
    $stmt = $conn->prepare("INSERT INTO appointments (pet_id, user_id, appointment_type, appointment_date, notes) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iisss", $pet_id, $_SESSION['user_id'], $appointment_type, $appointment_date, $notes);
    
    if ($stmt->execute()) {
        // Get pet name for notification
        $stmt_pet = $conn->prepare("SELECT name FROM pets WHERE pet_id = ?");
        $stmt_pet->bind_param("i", $pet_id);
        $stmt_pet->execute();
        $pet_result = $stmt_pet->get_result()->fetch_assoc();
        $pet_name = $pet_result['name'];
        
        // Create notification for admin
        $username = $_SESSION['username'];
        createAppointmentNotification($conn, $username, $pet_name, $appointment_date);
        
        $success = "Appointment scheduled successfully!";
        // Store success message for toast notification
        $_SESSION['toast_message'] = "New schedule appointment successfully added";
    } else {
        $error = "Error scheduling appointment. Please try again.";
    }
}

$stmt = $conn->prepare("SELECT pet_id, name FROM pets WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$pets = $stmt->get_result();

$stmt = $conn->prepare("
    SELECT a.*, p.name as pet_name 
    FROM appointments a 
    JOIN pets p ON a.pet_id = p.pet_id 
    WHERE a.user_id = ? 
    ORDER BY a.appointment_date DESC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$appointments = $stmt->get_result();

$appointmentTypes = [
    'routine_checkup' => ['name' => 'Routine Check-up', 'icon' => 'fa-stethoscope'],
    'vaccination' => ['name' => 'Vaccination', 'icon' => 'fa-syringe'],
    'grooming' => ['name' => 'Grooming', 'icon' => 'fa-cut'],
    'dental' => ['name' => 'Dental Care', 'icon' => 'fa-tooth'],
    'surgery' => ['name' => 'Surgery', 'icon' => 'fa-user-md'],
    'laboratory' => ['name' => 'Laboratory Tests', 'icon' => 'fa-flask'],
    'xray' => ['name' => 'X-Ray/Imaging', 'icon' => 'fa-x-ray'],
    'emergency' => ['name' => 'Emergency Care', 'icon' => 'fa-ambulance'],
    'physical_therapy' => ['name' => 'Physical Therapy', 'icon' => 'fa-hand-holding-medical'],
    'behavioral' => ['name' => 'Behavioral Consultation', 'icon' => 'fa-brain'],
    'nutrition' => ['name' => 'Nutrition Consultation', 'icon' => 'fa-apple-alt'],
    'deworming' => ['name' => 'Deworming', 'icon' => 'fa-bug'],
    'microchipping' => ['name' => 'Microchipping', 'icon' => 'fa-microchip'],
    'other' => ['name' => 'Other', 'icon' => 'fa-calendar']
];
// Include header AFTER setting any $_SESSION['toast_message'] so it shows on this page
include 'header.php';
?>

<style>
    .appointment-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s;
    }
    .appointment-card:hover {
        transform: translateY(-5px);
    }
    .status-badge {
        padding: 8px 12px;
        border-radius: 8px;
    }
    .type-icon {
        font-size: 2rem;
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
    }
    .emergency {
        border-left: 4px solid #e74a3b;
    }
    .surgery {
        border-left: 4px solid #f6c23e;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Appointments</h1>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addAppointmentModal">
            <i class="fas fa-plus me-2"></i>Schedule Appointment
        </button>
    </div>

    <?php // Success feedback handled via header toast; no inline alert ?>

    <div class="row g-4">
        <?php while ($appointment = $appointments->fetch_assoc()): 
            $appointmentInfo = $appointmentTypes[$appointment['appointment_type']] ?? $appointmentTypes['other'];
        ?>
            <div class="col-xl-4 col-md-6">
                <div class="appointment-card card <?php echo $appointment['appointment_type']; ?>">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="type-icon me-3">
                                <i class="fas <?php echo $appointmentInfo['icon']; ?>"></i>
                            </div>
                            <div>
                                <h5 class="card-title mb-1"><?php echo htmlspecialchars($appointment['pet_name']); ?></h5>
                                <p class="text-muted mb-0"><?php echo $appointmentInfo['name']; ?></p>
                            </div>
                        </div>
                        <div class="mb-3">
                            <p class="mb-1"><strong>Date & Time:</strong></p>
                            <p class="text-muted"><?php echo date('M d, Y h:i A', strtotime($appointment['appointment_date'])); ?></p>
                        </div>
                        <?php if ($appointment['notes']): ?>
                            <div class="mb-3">
                                <p class="mb-1"><strong>Notes:</strong></p>
                                <p class="text-muted"><?php echo htmlspecialchars($appointment['notes']); ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="text-end">
                            <span class="badge bg-<?php 
                                echo match($appointment['status']) {
                                    'scheduled' => 'primary',
                                    'completed' => 'success',
                                    'cancelled' => 'danger'
                                };
                            ?> status-badge">
                                <?php echo ucfirst($appointment['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>
<br>

<div class="modal fade" id="addAppointmentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Schedule New Appointment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Pet</label>
                        <select class="form-select" name="pet_id" required>
                            <option value="">Choose a pet</option>
                            <?php while ($pet = $pets->fetch_assoc()): ?>
                                <option value="<?php echo $pet['pet_id']; ?>">
                                    <?php echo htmlspecialchars($pet['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Appointment Type</label>
                        <select class="form-select" name="appointment_type" required>
                            <?php foreach ($appointmentTypes as $key => $type): ?>
                                <option value="<?php echo $key; ?>">
                                    <?php echo $type['name']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Date & Time</label>
                        <input type="datetime-local" class="form-control" name="appointment_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea class="form-control" name="notes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_appointment" class="btn btn-primary">Schedule Appointment</button>
                </div>
            </form>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
