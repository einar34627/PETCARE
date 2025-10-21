<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

if (isset($_POST['add_pet'])) {
    $species = isset($_POST['species']) ? 
        ($_POST['species'] === 'Other' && isset($_POST['other_species']) ? trim($_POST['other_species']) : trim($_POST['species']))
        : '';
    $name = trim($_POST['name']);
    $breed = isset($_POST['breed']) ? 
            ($_POST['breed'] === 'Other' ? trim($_POST['other_breed']) : trim($_POST['breed'])) 
            : '';
    $birth_date = $_POST['birth_date'];
    $weight = $_POST['weight'];
    $gender = $_POST['gender'];

    $stmt = $conn->prepare("INSERT INTO pets (user_id, name, species, breed, birth_date, weight, gender) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssds", $_SESSION['user_id'], $name, $species, $breed, $birth_date, $weight, $gender);

    if ($stmt->execute()) {
        $username = $_SESSION['username'];
        createPetNotification($conn, $username, $name);

        $success = "Pet added successfully!";
        $_SESSION['toast_message'] = "New pet successfully added";
    } else {
        $error = "Error adding pet. Please try again.";
    }
}

$stmt = $conn->prepare("SELECT * FROM pets WHERE user_id = ? ORDER BY name");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$pets = $stmt->get_result();

$pet_species = [
    'Dog' => [
        'icon' => 'fas fa-dog',
        'breeds' => [
            'Labrador Retriever',
            'German Shepherd',
            'Golden Retriever',
            'French Bulldog',
            'Bulldog',
            'Poodle',
            'Beagle',
            'Rottweiler',
            'Siberian Husky',
            'Chihuahua',
            'Other'
        ]
    ],
    'Cat' => [
        'icon' => 'fas fa-cat',
        'breeds' => [
            'Persian',
            'Maine Coon',
            'Siamese',
            'British Shorthair',
            'Ragdoll',
            'Bengal',
            'American Shorthair',
            'Sphynx',
            'Russian Blue',
            'Scottish Fold',
            'Other'
        ]
    ],
    'Rabbit' => [
        'icon' => 'fas fa-paw',
        'breeds' => [
            'Holland Lop',
            'Mini Rex',
            'Netherland Dwarf',
            'Dutch',
            'Lionhead',
            'Other'
        ]
    ],
    'Other' => [
        'icon' => 'fas fa-paw',
        'breeds' => ['Other']
    ]
];

include 'header.php';
?>

<style>
.pet-dashboard {
    background: linear-gradient(to right, #f8f9fc, #ffffff);
    padding: 2rem 0;
}
.section-header {
    position: relative;
    margin-bottom: 2rem;
}
.section-header::after {
    content: '';
    position: absolute;
    bottom: -10px;
    left: 0;
    width: 50px;
    height: 3px;
    background: #4e73df;
    border-radius: 2px;
}
.pet-card {
    border: none;
    border-radius: 20px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    background: white;
    overflow: hidden;
}
.pet-card:hover {
    transform: translateY(-10px);
    box-shadow: 0 15px 35px rgba(0,0,0,0.15);
}
.pet-header {
    background: linear-gradient(45deg, #4e73df, #2e59d9);
    padding: 1.5rem;
    color: white;
    border-radius: 20px 20px 0 0;
}
.pet-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 1rem;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}
.pet-avatar i {
    font-size: 2rem;
    color: #4e73df;
}
.pet-info {
    padding: 1.5rem;
}
.info-group {
    margin-bottom: 1rem;
    padding: 0.8rem;
    background: #f8f9fc;
    border-radius: 10px;
    transition: all 0.3s ease;
}
.info-group:hover {
    background: #eaecf4;
}
.info-label {
    font-size: 0.9rem;
    color: #858796;
    margin-bottom: 0.3rem;
}
.info-value {
    font-weight: 600;
    color: #2e59d9;
}
.pet-actions {
    padding: 1rem;
    background: #f8f9fc;
    border-radius: 0 0 20px 20px;
}
.action-btn {
    padding: 0.8rem 1.5rem;
    border-radius: 25px;
    font-weight: 500;
    transition: all 0.3s ease;
}
.action-btn:hover {
    transform: translateY(-2px);
}
.filter-card {
    background: white;
    border-radius: 15px;
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}
.search-input {
    border-radius: 25px;
    padding: 0.8rem 1.5rem;
    border: 2px solid #e3e6f0;
    transition: all 0.3s ease;
}
.search-input:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78,115,223,0.25);
}
.species-select {
    border-radius: 25px;
    padding: 0.8rem 1.5rem;
    border: 2px solid #e3e6f0;
}
.pagination {
    margin-top: 2rem;
}
.page-link {
    border: none;
    padding: 0.8rem 1.2rem;
    margin: 0 0.3rem;
    border-radius: 10px;
    color: #4e73df;
    transition: all 0.3s ease;
}
.page-link:hover {
    background: #4e73df;
    color: white;
    transform: translateY(-2px);
}
.page-item.active .page-link {
    background: #4e73df;
    color: white;
}
.modal-content {
    border-radius: 20px;
    border: none;
}
.modal-header {
    background: linear-gradient(45deg, #4e73df, #2e59d9);
    color: white;
    border-radius: 20px 20px 0 0;
    padding: 1.5rem;
}
.modal-body {
    padding: 2rem;
}
.form-control {
    border-radius: 10px;
    padding: 0.8rem 1.2rem;
    border: 2px solid #e3e6f0;
}
.form-control:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78,115,223,0.25);
}
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">My Pets</h1>
        <button class="btn btn-primary add-pet-btn" data-bs-toggle="modal" data-bs-target="#addPetModal">
            <i class="fas fa-plus me-2"></i>Add New Pet
        </button>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php while ($pet = $pets->fetch_assoc()): ?>
            <div class="col-xl-4 col-md-6">
                <div class="pet-card card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center mb-3">
                            <div class="me-3">
                                <?php
                                    // Fix: Prevent warning by using a default icon if the species is unknown
                                    $icon = 'fas fa-paw';
                                    if (isset($pet_species[$pet['species']]['icon'])) {
                                        $icon = $pet_species[$pet['species']]['icon'];
                                    }
                                ?>
                                <i class="<?php echo $icon; ?> fa-3x text-primary"></i>
                            </div>
                            <div>
                                <h5 class="card-title mb-1"><?php echo htmlspecialchars($pet['name']); ?></h5>
                                <p class="text-muted mb-0"><?php echo htmlspecialchars($pet['species']); ?></p>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <p class="mb-1"><strong>Breed:</strong></p>
                                <p class="text-muted"><?php echo htmlspecialchars($pet['breed']); ?></p>
                            </div>
                            <div class="col-6">
                                <p class="mb-1"><strong>Gender:</strong></p>
                                <p class="text-muted"><?php echo ucfirst($pet['gender']); ?></p>
                            </div>
                            <div class="col-6">
                                <p class="mb-1"><strong>Birth Date:</strong></p>
                                <p class="text-muted"><?php echo date('M d, Y', strtotime($pet['birth_date'])); ?></p>
                            </div>
                            <div class="col-6">
                                <p class="mb-1"><strong>Weight:</strong></p>
                                <p class="text-muted"><?php echo $pet['weight']; ?> kg</p>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button class="btn btn-info btn-sm view-pet-btn" data-pet-id="<?php echo $pet['pet_id']; ?>" data-bs-toggle="modal" data-bs-target="#viewPetModal">
                                <i class="fas fa-eye me-1"></i>View Details
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>
<br>
<div class="modal fade" id="addPetModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Pet</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addPetForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Pet Name</label>
                        <input type="text" class="form-control" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Species</label>
                        <select class="form-select" name="species" id="speciesSelect" required>
                            <option value="">Select Species</option>
                            <?php foreach ($pet_species as $species => $data): ?>
                                <option value="<?php echo $species; ?>"><?php echo $species; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="otherSpeciesInput" style="display: none;" class="mt-3">
                            <input type="text" class="form-control" name="other_species" placeholder="Enter species">
                        </div>
                    </div>
                    <div class="mb-3" id="breedContainer"></div>
                    <div class="mb-3">
                        <label class="form-label">Birth Date</label>
                        <input type="date" class="form-control" name="birth_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Weight (kg)</label>
                        <input type="number" step="0.01" class="form-control" name="weight" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gender</label>
                        <select class="form-select" name="gender" required>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="unknown">Unknown</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_pet" class="btn btn-primary">Add Pet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<div class="modal fade" id="viewPetModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pet Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4">
                    <div class="pet-icon mb-3">
                        <i id="petIcon" class="fas fa-paw fa-3x text-primary"></i>
                    </div>
                    <h4 id="petName" class="mb-1"></h4>
                    <p id="petSpecies" class="text-muted mb-3"></p>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="info-group">
                            <div class="info-label">Breed</div>
                            <div id="petBreed" class="info-value"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-group">
                            <div class="info-label">Gender</div>
                            <div id="petGender" class="info-value"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-group">
                            <div class="info-label">Birth Date</div>
                            <div id="petBirthDate" class="info-value"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-group">
                            <div class="info-label">Age</div>
                            <div id="petAge" class="info-value"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-group">
                            <div class="info-label">Weight</div>
                            <div id="petWeight" class="info-value"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
const petBreeds = <?php echo json_encode($pet_species); ?>;

document.addEventListener('DOMContentLoaded', function() {
    const speciesSelect = document.getElementById('speciesSelect');
    const breedContainer = document.getElementById('breedContainer');
    const addPetForm = document.getElementById('addPetForm');
    const otherSpeciesInput = document.getElementById('otherSpeciesInput');

    speciesSelect.addEventListener('change', function() {
        const selectedSpecies = this.value;
        const breeds = petBreeds[selectedSpecies]?.breeds || [];
        if (selectedSpecies === 'Other') {
            otherSpeciesInput.style.display = 'block';
            otherSpeciesInput.querySelector('input').required = true;
        } else {
            otherSpeciesInput.style.display = 'none';
            otherSpeciesInput.querySelector('input').required = false;
        }
        let breedHTML = `
            <label class="form-label">Breed</label>
            <select class="form-select" name="breed" id="breedSelect" required>
                <option value="">Select Breed</option>
                ${breeds.map(breed => `<option value="${breed}">${breed}</option>`).join('')}
            </select>
            <div id="otherBreedInput" style="display: none;" class="mt-3">
                <input type="text" class="form-control" name="other_breed" placeholder="Enter breed">
            </div>
        `;
        breedContainer.innerHTML = breedHTML;
        const breedSelect = document.getElementById('breedSelect');
        const otherBreedInput = document.getElementById('otherBreedInput');
        breedSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherBreedInput.style.display = 'block';
                otherBreedInput.querySelector('input').required = true;
            } else {
                otherBreedInput.style.display = 'none';
                otherBreedInput.querySelector('input').required = false;
            }
        });
    });

    addPetForm.addEventListener('submit', function(e) {
        const breedSelect = document.getElementById('breedSelect');
        const otherBreedInput = document.querySelector('input[name="other_breed"]');
        const otherSpeciesInputField = document.querySelector('input[name="other_species"]');
        if (speciesSelect.value === 'Other' && (!otherSpeciesInputField || !otherSpeciesInputField.value.trim())) {
            e.preventDefault();
            alert('Please enter the species name');
            return;
        }
        if (breedSelect && breedSelect.value === 'Other' && (!otherBreedInput || !otherBreedInput.value.trim())) {
            e.preventDefault();
            alert('Please enter the breed name');
            return;
        }
    });

    const viewPetButtons = document.querySelectorAll('.view-pet-btn');
    viewPetButtons.forEach(button => {
        button.addEventListener('click', function() {
            const petId = this.getAttribute('data-pet-id');
            loadPetDetails(petId);
        });
    });
});

function loadPetDetails(petId) {
    fetch(`get_pet_details.php?id=${petId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const pet = data.pet;
                const birthDate = new Date(pet.birth_date);
                const today = new Date();
                const age = calculateAge(birthDate, today);
                document.getElementById('petName').textContent = pet.name;
                document.getElementById('petSpecies').textContent = pet.species;
                document.getElementById('petBreed').textContent = pet.breed;
                document.getElementById('petGender').textContent = pet.gender.charAt(0).toUpperCase() + pet.gender.slice(1);
                document.getElementById('petBirthDate').textContent = new Date(pet.birth_date).toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric'
                });
                document.getElementById('petAge').textContent = age;
                document.getElementById('petWeight').textContent = `${pet.weight} kg`;
                const petIcon = document.getElementById('petIcon');
                petIcon.className = `${petBreeds[pet.species]?.icon || 'fas fa-paw'} fa-3x`;
            } else {
                alert('Error loading pet details');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading pet details');
        });
}

function calculateAge(birthDate, currentDate) {
    const diff = currentDate - birthDate;
    const ageDate = new Date(diff);
    const years = Math.abs(ageDate.getUTCFullYear() - 1970);
    const months = ageDate.getUTCMonth();
    const days = ageDate.getUTCDate() - 1;
    if (years > 0) {
        return `${years} year${years > 1 ? 's' : ''}`;
    } else if (months > 0) {
        return `${months} month${months > 1 ? 's' : ''}`;
    } else {
        return `${days} day${days > 1 ? 's' : ''}`;
    }
}
</script>

<?php include '../views/handler.php'; ?>