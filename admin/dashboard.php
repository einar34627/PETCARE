<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/login.php");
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

$stmt = $conn->prepare("SELECT COUNT(*) as total_users FROM users WHERE role = 'user'");
$stmt->execute();
$users_count = $stmt->get_result()->fetch_assoc()['total_users'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_pets FROM pets");
$stmt->execute();
$pets_count = $stmt->get_result()->fetch_assoc()['total_pets'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_appointments FROM appointments WHERE status = 'scheduled'");
$stmt->execute();
$appointments_count = $stmt->get_result()->fetch_assoc()['total_appointments'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_vaccinations FROM vaccinations");
$stmt->execute();
$vaccinations_count = $stmt->get_result()->fetch_assoc()['total_vaccinations'];

$stmt = $conn->prepare("SELECT species, COUNT(*) as count FROM pets GROUP BY species");
$stmt->execute();
$species_data = $stmt->get_result();
$species_labels = [];
$species_counts = [];
while ($row = $species_data->fetch_assoc()) {
    $species_labels[] = $row['species'];
    $species_counts[] = $row['count'];
}

$stmt = $conn->prepare("
    SELECT DATE_FORMAT(appointment_date, '%M') as month, 
           COUNT(*) as count 
    FROM appointments 
    WHERE appointment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY MONTH(appointment_date) 
    ORDER BY appointment_date
");
$stmt->execute();
$appointments_data = $stmt->get_result();
$appointment_labels = [];
$appointment_counts = [];
while ($row = $appointments_data->fetch_assoc()) {
    $appointment_labels[] = $row['month'];
    $appointment_counts[] = $row['count'];
}



include 'header.php';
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
    .data-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .data-card .card-header {
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
        border-radius: 15px 15px 0 0;
    }
    .badge-custom {
        padding: 8px 12px;
        border-radius: 8px;
    }
    .table-hover tbody tr:hover {
        background-color: rgba(78,115,223,0.05);
    }

</style>

<div class="container-fluid px-4">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h1>
        <div class="d-flex align-items-center">
            <!-- Generate Report Button -->
            <a href="reports.php" class="d-none d-sm-inline-block btn btn-primary shadow-sm">
                <i class="fas fa-download fa-sm text-white-50 me-2"></i>Generate Report
            </a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="stat-card card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-primary fw-bold">Total Users</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $users_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="stat-card card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-success fw-bold">Registered Pets</div>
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
            <div class="stat-card card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-info fw-bold">Pending Appointments</div>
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
            <div class="stat-card card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-xs text-uppercase mb-1 text-warning fw-bold">Total Vaccinations</div>
                            <div class="h3 mb-0 fw-bold text-gray-800"><?php echo $vaccinations_count; ?></div>
                        </div>
                        <div class="stat-icon">
                            <i class="fas fa-syringe"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-chart-pie me-1"></i>
                    Pet Species Distribution
                </div>
                <div class="card-body">
                    <canvas id="speciesChart" width="100%" height="50"></canvas>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-chart-bar me-1"></i>
                    Monthly Appointments
                </div>
                <div class="card-body">
                    <canvas id="appointmentsChart" width="100%" height="50"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-6">
            <div class="data-card card mb-4">
                <div class="card-header py-3 d-flex align-items-center">
                    <i class="fas fa-calendar me-2"></i>
                    <h6 class="m-0 fw-bold">Recent Appointments</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Pet Name</th>
                                    <th>Owner</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $conn->prepare("
                                    SELECT a.*, p.name as pet_name, u.username 
                                    FROM appointments a 
                                    JOIN pets p ON a.pet_id = p.pet_id 
                                    JOIN users u ON a.user_id = u.user_id 
                                    ORDER BY appointment_date DESC LIMIT 5
                                ");
                                $stmt->execute();
                                $appointments = $stmt->get_result();
                                while ($row = $appointments->fetch_assoc()):
                                    $status_class = $row['status'] === 'scheduled' ? 'primary' : 'success';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['pet_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($row['appointment_date'])); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $status_class; ?> badge-custom">
                                            <?php echo ucfirst($row['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="data-card card mb-4">
                <div class="card-header py-3 d-flex align-items-center">
                    <i class="fas fa-users me-2"></i>
                    <h6 class="m-0 fw-bold">New Users</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Joined Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $conn->prepare("
                                    SELECT username, email, created_at 
                                    FROM users 
                                    WHERE role = 'user' 
                                    ORDER BY created_at DESC LIMIT 5
                                ");
                                $stmt->execute();
                                $users = $stmt->get_result();
                                while ($row = $users->fetch_assoc()):
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const speciesCtx = document.getElementById('speciesChart');
new Chart(speciesCtx, {
    type: 'pie',
    data: {
        labels: <?php echo json_encode($species_labels); ?>,
        datasets: [{
            data: <?php echo json_encode($species_counts); ?>,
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

const appointmentsCtx = document.getElementById('appointmentsChart');
new Chart(appointmentsCtx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($appointment_labels); ?>,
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
