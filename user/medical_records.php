<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
include 'header.php';

$stmt = $conn->prepare("
    SELECT m.*, p.name as pet_name 
    FROM medical_records m 
    JOIN pets p ON m.pet_id = p.pet_id 
    WHERE p.user_id = ? 
    ORDER BY m.visit_date DESC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$records = $stmt->get_result();
?>

<style>
    .record-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s;
    }
    .record-card:hover {
        transform: translateY(-5px);
    }
    .record-icon {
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
    .timeline-item {
        position: relative;
        padding-left: 3rem;
    }
    .timeline-item::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 2px;
        background: #e3e6f0;
    }
    .timeline-item::after {
        content: '';
        position: absolute;
        left: -6px;
        top: 0;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        background: #4e73df;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Medical Records</h1>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <?php 
                    $current_pet = null;
                    while ($record = $records->fetch_assoc()): 
                        if ($current_pet !== $record['pet_name']):
                            if ($current_pet !== null) echo '</div>'; 
                            $current_pet = $record['pet_name'];
                    ?>
                        <h4 class="mb-4">
                            <i class="fas fa-paw me-2"></i><?php echo htmlspecialchars($record['pet_name']); ?>
                        </h4>
                        <div class="timeline">
                    <?php endif; ?>
                            <div class="timeline-item mb-4">
                                <div class="record-card card">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center mb-3">
                                            <div class="record-icon me-3">
                                                <i class="fas fa-notes-medical"></i>
                                            </div>
                                            <div>
                                                <h5 class="card-title mb-1">Visit on <?php echo date('M d, Y', strtotime($record['visit_date'])); ?></h5>
                                                <p class="text-muted mb-0">Dr. <?php echo htmlspecialchars($record['vet_name']); ?></p>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <p class="mb-1"><strong>Diagnosis:</strong></p>
                                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($record['diagnosis'])); ?></p>
                                        </div>
                                        <div class="mb-3">
                                            <p class="mb-1"><strong>Treatment:</strong></p>
                                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($record['treatment'])); ?></p>
                                        </div>
                                        <?php if ($record['next_visit_date']): ?>
                                            <div class="text-end">
                                                <span class="badge bg-info">
                                                    Next Visit: <?php echo date('M d, Y', strtotime($record['next_visit_date'])); ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                    <?php endwhile; ?>
                    <?php if ($current_pet !== null) echo '</div>'; ?>
                </div>
            </div>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
