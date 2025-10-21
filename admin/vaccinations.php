<?php
session_start();
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Accurate PH vaccine names per pet species
$species_vaccines = [
    "Dog" => [
        "Rabies",
        "5-in-1 (DHPPiL)",
        "6-in-1 (DHPPiL+Corona)",
        "Bordetella (Kennel Cough)",
        "Canine Parvovirus",
        "Canine Distemper",
        "Leptospirosis",
        "Canine Coronavirus",
        "Canine Parainfluenza"
    ],
    "Cat" => [
        "Rabies",
        "3-in-1 (FVRCP)",
        "Feline Leukemia Virus (FeLV)",
        "Feline Calicivirus",
        "Feline Herpesvirus (Viral Rhinotracheitis)",
        "Feline Panleukopenia"
    ],
    "Rabbit" => [
        "Rabies"
    ],
    "Hamster" => [
        "None"
    ],
    "Bird" => [
        "None"
    ],
    "Fish" => [
        "None"
    ],
    "Other" => [
        "None"
    ]
];

$showAddToast = false;
$showDeleteToast = false;
$showEditToast = false;

// Add Vaccination
if (isset($_POST['add_vaccination'])) {
    $pet_id = $_POST['pet_id'];
    $vaccine_name = $_POST['vaccine_name'];
    $date_given = $_POST['date_given'];
    $next_due_date = $_POST['next_due_date'];
    $vet_name = $_POST['vet_name'];
    
    $stmt = $conn->prepare("INSERT INTO vaccinations (pet_id, vaccine_name, date_given, next_due_date, vet_name) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $pet_id, $vaccine_name, $date_given, $next_due_date, $vet_name);
    if ($stmt->execute()) {
        $showAddToast = true;
        // Notify the pet owner about new vaccination
        try {
            $vaccination_id = $stmt->insert_id ? $stmt->insert_id : $conn->insert_id;
            $infoStmt = $conn->prepare("SELECT p.name as pet_name, u.user_id FROM pets p JOIN users u ON p.user_id = u.user_id WHERE p.pet_id = ?");
            $infoStmt->bind_param("i", $pet_id);
            $infoStmt->execute();
            $info = $infoStmt->get_result()->fetch_assoc();
            if ($info) {
                notifyVaccinationToUser($conn, $info['user_id'], $info['pet_name'], $vaccine_name, $date_given, $next_due_date, $vaccination_id);
            }
        } catch (Exception $e) {
            // Silently ignore notification errors
        }
    }
}

// Delete Vaccination
if (isset($_POST['delete_vaccination'])) {
    $vaccination_id = $_POST['vaccination_id'];
    $stmt = $conn->prepare("DELETE FROM vaccinations WHERE vaccination_id = ?");
    $stmt->bind_param("i", $vaccination_id);
    if ($stmt->execute()) {
        $showDeleteToast = true;
    }
}

// Edit Vaccination
if (isset($_POST['edit_vaccination'])) {
    $vaccination_id = $_POST['vaccination_id'];
    $vaccine_name = $_POST['vaccine_name'];
    $date_given = $_POST['date_given'];
    $next_due_date = $_POST['next_due_date'];
    $vet_name = $_POST['vet_name'];
    
    $stmt = $conn->prepare("UPDATE vaccinations SET vaccine_name = ?, date_given = ?, next_due_date = ?, vet_name = ? WHERE vaccination_id = ?");
    $stmt->bind_param("ssssi", $vaccine_name, $date_given, $next_due_date, $vet_name, $vaccination_id);
    if ($stmt->execute()) {
        $showEditToast = true;
    }
}

include 'header.php';

// Get vaccinations
$stmt = $conn->prepare("
    SELECT v.*, p.name as pet_name, u.username as owner_name, p.species
    FROM vaccinations v 
    JOIN pets p ON v.pet_id = p.pet_id 
    JOIN users u ON p.user_id = u.user_id 
    ORDER BY v.date_given DESC
");
$stmt->execute();
$vaccinations = $stmt->get_result();

// Get pets
$stmt = $conn->prepare("SELECT pet_id, name, species FROM pets");
$stmt->execute();
$pets = $stmt->get_result();
?>

<style>
    .vaccination-table {
        background: white;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .date-badge {
        padding: 8px 12px;
        border-radius: 8px;
        background: #e8f4ff;
        color: #2c5282;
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
    <h1 class="mt-4">Vaccination Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage Pet Vaccinations</li>
    </ol>

    <div class="mb-4">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addVaccinationModal">
            <i class="fas fa-plus me-2"></i>Add New Vaccination
        </button>
    </div>

    <div class="card mb-4 vaccination-table">
        <div class="card-header">
            <i class="fas fa-syringe me-1"></i>
            Vaccinations List
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Pet Name</th>
                            <th>Species</th>
                            <th>Owner</th>
                            <th>Vaccine</th>
                            <th>Date Given</th>
                            <th>Next Due Date</th>
                            <th>Veterinarian</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($vaccination = $vaccinations->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($vaccination['pet_name']); ?></td>
                            <td><?php echo htmlspecialchars($vaccination['species']); ?></td>
                            <td><?php echo htmlspecialchars($vaccination['owner_name']); ?></td>
                            <td><?php echo htmlspecialchars($vaccination['vaccine_name']); ?></td>
                            <td><span class="date-badge"><?php echo date('M d, Y', strtotime($vaccination['date_given'])); ?></span></td>
                            <td><span class="date-badge"><?php echo date('M d, Y', strtotime($vaccination['next_due_date'])); ?></span></td>
                            <td><?php echo htmlspecialchars($vaccination['vet_name']); ?></td>
                            <td>
                                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#editModal<?php echo $vaccination['vaccination_id']; ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModal<?php echo $vaccination['vaccination_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>

                        <div class="modal fade" id="editModal<?php echo $vaccination['vaccination_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Vaccination</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="vaccination_id" value="<?php echo $vaccination['vaccination_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Vaccine Name</label>
                                                <select class="form-select" name="vaccine_name" required>
                                                    <option value="">Select Vaccine</option>
                                                    <?php
                                                    $edit_species = $vaccination['species'];
                                                    $edit_vaccines = isset($species_vaccines[$edit_species]) ? $species_vaccines[$edit_species] : $species_vaccines['Other'];
                                                    foreach ($edit_vaccines as $vac): ?>
                                                        <option value="<?php echo $vac; ?>" <?php if ($vaccination['vaccine_name'] == $vac) echo 'selected'; ?>>
                                                            <?php echo $vac; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Date Given</label>
                                                <input type="date" class="form-control" name="date_given"
                                                       value="<?php echo $vaccination['date_given']; ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Next Due Date</label>
                                                <input type="date" class="form-control" name="next_due_date"
                                                       value="<?php echo $vaccination['next_due_date']; ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Veterinarian Name</label>
                                                <input type="text" class="form-control" name="vet_name"
                                                       value="<?php echo htmlspecialchars($vaccination['vet_name']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="edit_vaccination" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModal<?php echo $vaccination['vaccination_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete Vaccination</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete this vaccination record?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="vaccination_id" value="<?php echo $vaccination['vaccination_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_vaccination" class="btn btn-danger">Delete</button>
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

<?php
// Prepare pet data for JS
$pets_arr = [];
$pets->data_seek(0);
while ($pet = $pets->fetch_assoc()) {
    $pets_arr[$pet['pet_id']] = $pet['species'];
}
?>

<div class="modal fade" id="addVaccinationModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Vaccination</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pet</label>
                        <select class="form-select" name="pet_id" id="petSelect" required onchange="updateVaccineOptions()">
                            <option value="">Select Pet</option>
                            <?php
                            $pets->data_seek(0);
                            while ($pet = $pets->fetch_assoc()): ?>
                                <option value="<?php echo $pet['pet_id']; ?>" data-species="<?php echo $pet['species']; ?>">
                                    <?php echo htmlspecialchars($pet['name']); ?> (<?php echo htmlspecialchars($pet['species']); ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vaccine Name</label>
                        <select class="form-select" name="vaccine_name" id="vaccineSelect" required>
                            <option value="">Select Vaccine</option>
                            <!-- JS will populate -->
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Date Given</label>
                        <input type="date" class="form-control" name="date_given" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Next Due Date</label>
                        <input type="date" class="form-control" name="next_due_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Veterinarian Name</label>
                        <input type="text" class="form-control" name="vet_name" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_vaccination" class="btn btn-primary">Add Vaccination</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap Toast for Success (Add/Edit/Delete like billing) -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 1200;">
    <div id="successAddToast" class="toast toast-success align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-check-circle me-2"></i>
                Vaccination successfully added!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successEditToast" class="toast toast-info align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-edit me-2"></i>
                Vaccination successfully updated!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successDeleteToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-trash-alt me-2"></i>
                Vaccination successfully deleted!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
const speciesVaccines = <?php echo json_encode($species_vaccines); ?>;
const petSpecies = <?php echo json_encode($pets_arr); ?>;

function updateVaccineOptions() {
    const petSelect = document.getElementById('petSelect');
    const vaccineSelect = document.getElementById('vaccineSelect');
    let selectedPet = petSelect.value;
    let species = petSpecies[selectedPet] || 'Other';
    let vaccines = speciesVaccines[species] || speciesVaccines['Other'];
    vaccineSelect.innerHTML = '<option value="">Select Vaccine</option>';
    if (vaccines.length === 1 && vaccines[0] === "None") {
        vaccineSelect.innerHTML += '<option value="None">None</option>';
    } else {
        vaccines.forEach(function(vac) {
            vaccineSelect.innerHTML += '<option value="'+vac+'">'+vac+'</option>';
        });
    }
}
document.addEventListener("DOMContentLoaded", function() {
    updateVaccineOptions();
    <?php if ($showAddToast): ?>
        var toastElem = document.getElementById('successAddToast');
        if (toastElem) {
            var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
            toast.show();
        }
        var addVaccModal = document.getElementById('addVaccinationModal');
        if (addVaccModal) {
            var modalInstance = bootstrap.Modal.getInstance(addVaccModal);
            if (modalInstance) modalInstance.hide();
        }
    <?php endif; ?>
    <?php if ($showEditToast): ?>
        var toastElem3 = document.getElementById('successEditToast');
        if (toastElem3) {
            var toast3 = new bootstrap.Toast(toastElem3, { delay: 3500 });
            toast3.show();
        }
    <?php endif; ?>
    <?php if ($showDeleteToast): ?>
        var toastElem2 = document.getElementById('successDeleteToast');
        if (toastElem2) {
            var toast2 = new bootstrap.Toast(toastElem2, { delay: 3500 });
            toast2.show();
        }
    <?php endif; ?>
});
</script>

<?php include '../views/handler.php'; ?>