<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$showEditToast = false;
$showDeleteToast = false;

if (isset($_POST['delete_pet'])) {
    $pet_id = $_POST['pet_id'];
    $stmt = $conn->prepare("DELETE FROM pets WHERE pet_id = ?");
    $stmt->bind_param("i", $pet_id);
    if ($stmt->execute()) {
        $showDeleteToast = true;
    }
}

if (isset($_POST['edit_pet'])) {
    $pet_id = $_POST['pet_id'];
    $name = $_POST['name'];
    $species = $_POST['species'];
    $breed = $_POST['breed'];
    $birth_date = $_POST['birth_date'];
    $weight = $_POST['weight'];
    $gender = $_POST['gender'];
    
    $stmt = $conn->prepare("UPDATE pets SET name = ?, species = ?, breed = ?, birth_date = ?, weight = ?, gender = ? WHERE pet_id = ?");
    $stmt->bind_param("ssssdsi", $name, $species, $breed, $birth_date, $weight, $gender, $pet_id);
    if ($stmt->execute()) {
        $showEditToast = true;
    }
}

include 'header.php';

$stmt = $conn->prepare("
    SELECT p.*, u.username as owner_name 
    FROM pets p 
    JOIN users u ON p.user_id = u.user_id 
    ORDER BY p.name ASC
");
$stmt->execute();
$pets = $stmt->get_result();
?>

<style>
    .pet-table {
        background: white;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .table-responsive {
        border-radius: 15px;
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
    .pet-badge {
        padding: 8px 12px;
        border-radius: 8px;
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
    <h1 class="mt-4">Pet Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage Registered Pets</li>
    </ol>

    <div class="card mb-4 pet-table">
        <div class="card-header">
            <i class="fas fa-paw me-1"></i>
            Pets List
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Owner</th>
                            <th>Species</th>
                            <th>Breed</th>
                            <th>Gender</th>
                            <th>Birth Date</th>
                            <th>Weight (kg)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($pet = $pets->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pet['name']); ?></td>
                            <td><?php echo htmlspecialchars($pet['owner_name']); ?></td>
                            <td><?php echo htmlspecialchars($pet['species']); ?></td>
                            <td><?php echo htmlspecialchars($pet['breed']); ?></td>
                            <td>
                                <span class="badge bg-info pet-badge">
                                    <?php echo ucfirst($pet['gender']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($pet['birth_date'])); ?></td>
                            <td><?php echo number_format($pet['weight'], 2); ?></td>
                            <td class="action-buttons">
                                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#editModal<?php echo $pet['pet_id']; ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModal<?php echo $pet['pet_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>

                        <div class="modal fade" id="editModal<?php echo $pet['pet_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Pet</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="pet_id" value="<?php echo $pet['pet_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Name</label>
                                                <input type="text" class="form-control" name="name" 
                                                       value="<?php echo htmlspecialchars($pet['name']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Species</label>
                                                <input type="text" class="form-control" name="species" 
                                                       value="<?php echo htmlspecialchars($pet['species']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Breed</label>
                                                <input type="text" class="form-control" name="breed" 
                                                       value="<?php echo htmlspecialchars($pet['breed']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Birth Date</label>
                                                <input type="date" class="form-control" name="birth_date" 
                                                       value="<?php echo $pet['birth_date']; ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Weight (kg)</label>
                                                <input type="number" step="0.01" class="form-control" name="weight" 
                                                       value="<?php echo $pet['weight']; ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Gender</label>
                                                <select class="form-select" name="gender" required>
                                                    <option value="male" <?php echo $pet['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                                    <option value="female" <?php echo $pet['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                                    <option value="unknown" <?php echo $pet['gender'] === 'unknown' ? 'selected' : ''; ?>>Unknown</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="edit_pet" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModal<?php echo $pet['pet_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete Pet</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete pet: <?php echo htmlspecialchars($pet['name']); ?>?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="pet_id" value="<?php echo $pet['pet_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_pet" class="btn btn-danger">Delete</button>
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
    <div id="successEditToast" class="toast toast-info align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-edit me-2"></i>
                Pet successfully updated!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successDeleteToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-trash-alt me-2"></i>
                Pet successfully deleted!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    <?php if ($showEditToast): ?>
        var toastElem = document.getElementById('successEditToast');
        if (toastElem) {
            var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
            toast.show();
        }
        <?php
        $pets->data_seek(0);
        while ($pet = $pets->fetch_assoc()) {
            echo "var editModal = document.getElementById('editModal{$pet['pet_id']}');";
            echo "if (editModal) {";
            echo "var modalInstance = bootstrap.Modal.getInstance(editModal);";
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
        $pets->data_seek(0);
        while ($pet = $pets->fetch_assoc()) {
            echo "var deleteModal = document.getElementById('deleteModal{$pet['pet_id']}');";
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