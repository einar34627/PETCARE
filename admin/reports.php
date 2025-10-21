<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

include 'header.php';

$stmt = $conn->prepare("SELECT COUNT(*) as total_users FROM users WHERE role = 'user'");
$stmt->execute();
$users_count = $stmt->get_result()->fetch_assoc()['total_users'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_pets FROM pets");
$stmt->execute();
$pets_count = $stmt->get_result()->fetch_assoc()['total_pets'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_appointments FROM appointments");
$stmt->execute();
$appointments_count = $stmt->get_result()->fetch_assoc()['total_appointments'];

$stmt = $conn->prepare("SELECT COUNT(*) as total_vaccinations FROM vaccinations");
$stmt->execute();
$vaccinations_count = $stmt->get_result()->fetch_assoc()['total_vaccinations'];
?>

<style>
    @media print {
        .sidebar,
        .navbar,
        .no-print,
        footer {
            display: none !important;
        }
        .col-md-9,
        .col-lg-10 {
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        body {
            padding: 0;
            margin: 0;
        }
        #printArea {
            margin: 0;
            padding: 15px;
        }
        .container-fluid {
            width: 100%;
            padding: 0;
        }
    }
</style>


<div class="container-fluid px-4" id="printArea">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-gray-800">System Report</h1>
        <button onclick="window.print()" class="btn btn-primary no-print">
            <i class="fas fa-print me-2"></i>Print Report
        </button>
    </div>

    <div class="card report-card mb-4">
        <div class="card-body">
            <h5><i class="fas fa-calendar me-2"></i>Report Generated: <?php echo date('F d, Y h:i A'); ?></h5>
        </div>
    </div>

    <div class="card report-card mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-chart-pie me-2"></i>System Statistics</h5>
        </div>
        <div class="card-body">
            <table class="table stats-table">
                <tr>
                    <td><strong><i class="fas fa-users me-2"></i>Total Users:</strong></td>
                    <td><?php echo $users_count; ?></td>
                </tr>
                <tr>
                    <td><strong><i class="fas fa-paw me-2"></i>Registered Pets:</strong></td>
                    <td><?php echo $pets_count; ?></td>
                </tr>
                <tr>
                    <td><strong><i class="fas fa-calendar-check me-2"></i>Total Appointments:</strong></td>
                    <td><?php echo $appointments_count; ?></td>
                </tr>
                <tr>
                    <td><strong><i class="fas fa-syringe me-2"></i>Total Vaccinations:</strong></td>
                    <td><?php echo $vaccinations_count; ?></td>
                </tr>
            </table>
        </div>
    </div>

    <div class="card report-card mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Activities</h5>
        </div>
        <div class="card-body">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Pet Name</th>
                        <th>Owner</th>
                        <th>Activity Type</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $stmt = $conn->prepare("
                        SELECT 
                            a.appointment_date,
                            p.name as pet_name,
                            u.username,
                            a.appointment_type,
                            a.status
                        FROM appointments a
                        JOIN pets p ON a.pet_id = p.pet_id
                        JOIN users u ON a.user_id = u.user_id
                        ORDER BY a.appointment_date DESC
                        LIMIT 10
                    ");
                    $stmt->execute();
                    $activities = $stmt->get_result();
                    while ($row = $activities->fetch_assoc()):
                    ?>
                    <tr>
                        <td><?php echo date('M d, Y', strtotime($row['appointment_date'])); ?></td>
                        <td><?php echo htmlspecialchars($row['pet_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['username']); ?></td>
                        <td><?php echo ucfirst($row['appointment_type']); ?></td>
                        <td>
                            <span class="badge bg-<?php echo $row['status'] === 'completed' ? 'success' : 'primary'; ?>">
                                <?php echo ucfirst($row['status']); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card report-card mb-4">
        <div class="card-body text-center">
            <p class="mb-0">End of Report - Care Vet Center System</p>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
