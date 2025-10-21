<?php
session_start(); // IMPORTANT: start session at the very top!

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}

require_once '../config/database.php';
include 'header.php';

$stmt = $conn->prepare("SELECT COUNT(*) as total_pets FROM pets WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$pets_count = $stmt->get_result()->fetch_assoc()['total_pets'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_appointments FROM appointments WHERE user_id = ? AND status = 'scheduled'");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$appointments_count = $stmt->get_result()->fetch_assoc()['total_appointments'];

$stmt = $conn->prepare("
    SELECT COUNT(*) as total_vaccinations 
    FROM vaccinations v 
    JOIN pets p ON v.pet_id = p.pet_id 
    WHERE p.user_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$vaccinations_count = $stmt->get_result()->fetch_assoc()['total_vaccinations'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_reminders FROM reminders WHERE user_id = ? AND status = 'active'");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$reminders_count = $stmt->get_result()->fetch_assoc()['total_reminders'];

$stmt = $conn->prepare("
    SELECT v.vaccine_name, COUNT(*) as count 
    FROM vaccinations v 
    JOIN pets p ON v.pet_id = p.pet_id 
    WHERE p.user_id = ? 
    GROUP BY v.vaccine_name
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$vaccine_data = $stmt->get_result();
$vaccine_labels = [];
$vaccine_counts = [];
while ($row = $vaccine_data->fetch_assoc()) {
    $vaccine_labels[] = $row['vaccine_name'];
    $vaccine_counts[] = $row['count'];
}

$stmt = $conn->prepare("
    SELECT DATE_FORMAT(appointment_date, '%M') as month, COUNT(*) as count 
    FROM appointments 
    WHERE user_id = ? AND appointment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY MONTH(appointment_date) 
    ORDER BY appointment_date
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$monthly_data = $stmt->get_result();
$month_labels = [];
$appointment_counts = [];
while ($row = $monthly_data->fetch_assoc()) {
    $month_labels[] = $row['month'];
    $appointment_counts[] = $row['count'];
}
?>

<style>
    .stat-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s ease;
    }
    .stat-card:hover {
        transform: translateY(-5px);
    }
    .stat-icon {
        font-size: 2.5rem;
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }
    .chart-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .pet-card {
        transition: transform 0.3s;
    }
    .pet-card:hover {
        transform: translateY(-5px);
    }
</style>

<div class="container-fluid px-4">
    <h1 class="mt-4">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Dashboard Overview</li>
    </ol>

    <div class="row g-4 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="stat-card card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-primary fw-bold">My Pets</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $pets_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-paw"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-success fw-bold">Appointments</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $appointments_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-calendar"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-info fw-bold">Vaccinations</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $vaccinations_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-syringe"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-warning fw-bold">Active Reminders</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $reminders_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-bell"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="chart-card card">
                <div class="card-header">
                    <i class="fas fa-chart-pie me-1"></i>
                    Vaccination Distribution
                </div>
                <div class="card-body">
                    <canvas id="vaccinationChart" width="100%" height="50"></canvas>
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="chart-card card">
                <div class="card-header">
                    <i class="fas fa-chart-bar me-1"></i>
                    Monthly Appointments
                </div>
                <div class="card-body">
                    <canvas id="appointmentChart" width="100%" height="50"></canvas>
                </div>
            </div>
        </div>
    </div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <i class="fas fa-calendar me-1"></i>
                Upcoming Appointments
            </div>
            <div class="card-body">
                <?php
                $stmt = $conn->prepare("
                    SELECT a.*, p.name as pet_name 
                    FROM appointments a 
                    JOIN pets p ON a.pet_id = p.pet_id 
                    WHERE a.user_id = ? AND a.status = 'scheduled' 
                    ORDER BY a.appointment_date ASC 
                    LIMIT 5
                ");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $appointments = $stmt->get_result();
                ?>

                <?php if ($appointments->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Pet</th>
                                    <th>Type</th>
                                    <th>Date & Time</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($appointment = $appointments->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($appointment['pet_name']); ?></td>
                                        <td>
                                            <span class="badge bg-info">
                                                <?php 
                                                $type = str_replace('_', ' ', $appointment['appointment_type']);
                                                echo ucwords($type); 
                                                ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y h:i A', strtotime($appointment['appointment_date'])); ?></td>
                                        <td>
                                            <span class="badge bg-primary">
                                                <?php echo ucfirst($appointment['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                        <p class="text-muted mb-0">No upcoming appointments</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card mb-4">
            <div class="card-header bg-warning text-white">
                <i class="fas fa-bell me-1"></i>
                Active Reminders
            </div>
            <div class="card-body">
                <?php
                $stmt = $conn->prepare("
                    SELECT r.*, p.name as pet_name 
                    FROM reminders r 
                    LEFT JOIN pets p ON r.pet_id = p.pet_id 
                    WHERE r.user_id = ? AND r.status = 'active' 
                    ORDER BY r.reminder_date ASC 
                    LIMIT 5
                ");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $reminders = $stmt->get_result();
                ?>

                <?php if ($reminders->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Pet</th>
                                    <th>Date & Time</th>
                                    <th>Recurring</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($reminder = $reminders->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($reminder['reminder_type']); ?></td>
                                        <td>
                                            <?php echo $reminder['pet_name'] ? htmlspecialchars($reminder['pet_name']) : 'General'; ?>
                                        </td>
                                        <td><?php echo date('M d, Y h:i A', strtotime($reminder['reminder_date'])); ?></td>
                                        <td>
                                            <?php if ($reminder['is_recurring']): ?>
                                                <span class="badge bg-info">
                                                    <?php echo ucfirst($reminder['recurring_interval']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">No</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                        <p class="text-muted mb-0">No active reminders</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const vaccinationCtx = document.getElementById('vaccinationChart');
new Chart(vaccinationCtx, {
    type: 'pie',
    data: {
        labels: <?php echo json_encode($vaccine_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($vaccine_counts); ?>,
            backgroundColor: [
                '#4e73df',
                '#1cc88a',
                '#36b9cc',
                '#f6c23e',
                '#e74a3b'
            ]
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

const appointmentCtx = document.getElementById('appointmentChart');
new Chart(appointmentCtx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($month_labels); ?>,
        datasets: [{
            label: 'Number of Appointments',
            data: <?php echo json_encode($appointment_counts); ?>,
            backgroundColor: '#4e73df',
            borderColor: '#4e73df',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
});
</script>

    <?php include '../views/handler.php'; ?>
