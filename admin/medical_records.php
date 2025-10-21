<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$showAddToast = false;
$showEditToast = false;
$showDeleteToast = false;

if (isset($_POST['add_record'])) {
    $pet_id = $_POST['pet_id'];
    $visit_date = $_POST['visit_date'];
    $diagnosis = $_POST['diagnosis'];
    $treatment = $_POST['treatment'];
    $vet_name = $_POST['vet_name'];
    $next_visit_date = $_POST['next_visit_date'];
    
    $stmt = $conn->prepare("INSERT INTO medical_records (pet_id, visit_date, diagnosis, treatment, vet_name, next_visit_date) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssss", $pet_id, $visit_date, $diagnosis, $treatment, $vet_name, $next_visit_date);
    if ($stmt->execute()) {
        $showAddToast = true;
    }
}

if (isset($_POST['delete_record'])) {
    $record_id = $_POST['record_id'];
    $stmt = $conn->prepare("DELETE FROM medical_records WHERE record_id = ?");
    $stmt->bind_param("i", $record_id);
    if ($stmt->execute()) {
        $showDeleteToast = true;
    }
}

if (isset($_POST['edit_record'])) {
    $record_id = $_POST['record_id'];
    $visit_date = $_POST['visit_date'];
    $diagnosis = $_POST['diagnosis'];
    $treatment = $_POST['treatment'];
    $vet_name = $_POST['vet_name'];
    $next_visit_date = $_POST['next_visit_date'];
    
    $stmt = $conn->prepare("UPDATE medical_records SET visit_date = ?, diagnosis = ?, treatment = ?, vet_name = ?, next_visit_date = ? WHERE record_id = ?");
    $stmt->bind_param("sssssi", $visit_date, $diagnosis, $treatment, $vet_name, $next_visit_date, $record_id);
    if ($stmt->execute()) {
        $showEditToast = true;
    }
}

include 'header.php';

$stmt = $conn->prepare("
    SELECT m.*, p.name as pet_name, u.username as owner_name 
    FROM medical_records m 
    JOIN pets p ON m.pet_id = p.pet_id 
    JOIN users u ON p.user_id = u.user_id 
    ORDER BY m.visit_date DESC
");
$stmt->execute();
$records = $stmt->get_result();

$stmt = $conn->prepare("SELECT pet_id, name FROM pets");
$stmt->execute();
$pets = $stmt->get_result();
?>

<style>
    .medical-table {
        background: white;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .record-card {
        border: none;
        border-radius: 15px;
        transition: transform 0.3s;
    }
    .record-card:hover {
        transform: translateY(-5px);
    }
    .modal-content {
        border-radius: 15px;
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
    <h1 class="mt-4">Medical Records Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage Pet Medical Records</li>
    </ol>

    <div class="mb-4">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRecordModal">
            <i class="fas fa-plus me-2"></i>Add New Record
        </button>
    </div>

    <div class="card mb-4 medical-table">
        <div class="card-header">
            <i class="fas fa-notes-medical me-1"></i>
            Medical Records List
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Visit Date</th>
                            <th>Pet Name</th>
                            <th>Owner</th>
                            <th>Diagnosis</th>
                            <th>Treatment</th>
                            <th>Vet Name</th>
                            <th>Next Visit</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($record = $records->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($record['visit_date'])); ?></td>
                            <td><?php echo htmlspecialchars($record['pet_name']); ?></td>
                            <td><?php echo htmlspecialchars($record['owner_name']); ?></td>
                            <td><?php echo htmlspecialchars($record['diagnosis']); ?></td>
                            <td><?php echo htmlspecialchars($record['treatment']); ?></td>
                            <td><?php echo htmlspecialchars($record['vet_name']); ?></td>
                            <td><?php echo date('M d, Y', strtotime($record['next_visit_date'])); ?></td>
                            <td>
                                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#editModal<?php echo $record['record_id']; ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModal<?php echo $record['record_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>

                        <div class="modal fade" id="editModal<?php echo $record['record_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Medical Record</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="record_id" value="<?php echo $record['record_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Visit Date</label>
                                                <input type="date" class="form-control" name="visit_date" 
                                                       value="<?php echo $record['visit_date']; ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Diagnosis</label>
                                                <textarea class="form-control" name="diagnosis" required><?php echo htmlspecialchars($record['diagnosis']); ?></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Treatment</label>
                                                <textarea class="form-control" name="treatment" required><?php echo htmlspecialchars($record['treatment']); ?></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Veterinarian Name</label>
                                                <input type="text" class="form-control" name="vet_name" 
                                                       value="<?php echo htmlspecialchars($record['vet_name']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Next Visit Date</label>
                                                <input type="date" class="form-control" name="next_visit_date" 
                                                       value="<?php echo $record['next_visit_date']; ?>">
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="edit_record" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModal<?php echo $record['record_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete Medical Record</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete this medical record?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="record_id" value="<?php echo $record['record_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_record" class="btn btn-danger">Delete</button>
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

<div class="modal fade" id="addRecordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Medical Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pet</label>
                        <select class="form-select" name="pet_id" required>
                            <?php while ($pet = $pets->fetch_assoc()): ?>
                                <option value="<?php echo $pet['pet_id']; ?>">
                                    <?php echo htmlspecialchars($pet['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Visit Date</label>
                        <input type="date" class="form-control" name="visit_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Diagnosis</label>
                        <textarea class="form-control" name="diagnosis" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Treatment</label>
                        <textarea class="form-control" name="treatment" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Veterinarian Name</label>
                        <input type="text" class="form-control" name="vet_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Next Visit Date</label>
                        <input type="date" class="form-control" name="next_visit_date">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_record" class="btn btn-primary">Add Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap Toasts -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 1200;">
    <div id="successAddToast" class="toast toast-success align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-check-circle me-2"></i>
                Medical record successfully added!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successEditToast" class="toast toast-info align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-edit me-2"></i>
                Medical record successfully updated!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successDeleteToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-trash-alt me-2"></i>
                Medical record successfully deleted!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    <?php if ($showAddToast): ?>
        var toastElem = document.getElementById('successAddToast');
        if (toastElem) {
            var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
            toast.show();
        }
        var addModal = document.getElementById('addRecordModal');
        if (addModal) {
            var modalInstance = bootstrap.Modal.getInstance(addModal);
            if (modalInstance) modalInstance.hide();
        }
    <?php endif; ?>
    <?php if ($showEditToast): ?>
        var toastElem2 = document.getElementById('successEditToast');
        if (toastElem2) {
            var toast2 = new bootstrap.Toast(toastElem2, { delay: 3500 });
            toast2.show();
        }
    <?php endif; ?>
    <?php if ($showDeleteToast): ?>
        var toastElem3 = document.getElementById('successDeleteToast');
        if (toastElem3) {
            var toast3 = new bootstrap.Toast(toastElem3, { delay: 3500 });
            toast3.show();
        }
    <?php endif; ?>
});
</script>

<?php include '../views/handler.php'; ?>