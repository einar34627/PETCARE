<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
include 'header.php';

$stmt = $conn->prepare("
    SELECT v.*, p.name as pet_name 
    FROM vaccinations v 
    JOIN pets p ON v.pet_id = p.pet_id 
    WHERE p.user_id = ? 
    ORDER BY p.name, v.date_given DESC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$vaccinations = $stmt->get_result();
?>

<style>
    .vaccination-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s;
    }
    .vaccination-card:hover {
        transform: translateY(-5px);
    }
    .vaccine-icon {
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
    .due-soon {
        border-left: 4px solid #f6c23e;
    }
    .overdue {
        border-left: 4px solid #e74a3b;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Vaccination Records</h1>
    </div>

    <div class="row g-4">
        <?php 
        $current_pet = null;
        while ($vaccination = $vaccinations->fetch_assoc()): 
            $days_until_due = (strtotime($vaccination['next_due_date']) - time()) / (60 * 60 * 24);
            $status_class = '';
            if ($days_until_due < 0) {
                $status_class = 'overdue';
            } elseif ($days_until_due < 30) {
                $status_class = 'due-soon';
            }
        ?>
            <?php if ($current_pet !== $vaccination['pet_name']): ?>
                <?php $current_pet = $vaccination['pet_name']; ?>
                <div class="col-12">
                    <h4 class="mb-3">
                        <i class="fas fa-paw me-2"></i><?php echo htmlspecialchars($vaccination['pet_name']); ?>
                    </h4>
                </div>
            <?php endif; ?>

            <div class="col-xl-4 col-md-6">
                <div class="vaccination-card card <?php echo $status_class; ?>">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="vaccine-icon me-3">
                                <i class="fas fa-syringe"></i>
                            </div>
                            <div>
                                <h5 class="card-title mb-1"><?php echo htmlspecialchars($vaccination['vaccine_name']); ?></h5>
                                <p class="text-muted mb-0">Dr. <?php echo htmlspecialchars($vaccination['vet_name']); ?></p>
                            </div>
                        </div>
                        <div class="mb-3">
                            <p class="mb-1"><strong>Date Given:</strong></p>
                            <p class="text-muted"><?php echo date('M d, Y', strtotime($vaccination['date_given'])); ?></p>
                        </div>
                        <div class="mb-3">
                            <p class="mb-1"><strong>Next Due Date:</strong></p>
                            <p class="text-muted"><?php echo date('M d, Y', strtotime($vaccination['next_due_date'])); ?></p>
                        </div>
                        <div class="text-end">
                            <?php if ($days_until_due < 0): ?>
                                <span class="badge bg-danger">Overdue</span>
                            <?php elseif ($days_until_due < 30): ?>
                                <span class="badge bg-warning">Due Soon</span>
                            <?php else: ?>
                                <span class="badge bg-success">Up to Date</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>
<br>
    <?php include '../views/handler.php'; ?>
