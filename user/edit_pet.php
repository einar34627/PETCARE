<?php
require_once '../config/database.php';
include 'header.php';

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
    'Bird' => [
        'icon' => 'fas fa-dove',
        'breeds' => [
            'Parakeet',
            'Cockatiel',
            'Lovebird',
            'Canary',
            'African Grey Parrot',
            'Cockatoo',
            'Macaw',
            'Finch',
            'Other'
        ]
    ],
    'Fish' => [
        'icon' => 'fas fa-fish',
        'breeds' => [
            'Goldfish',
            'Betta',
            'Guppy',
            'Angelfish',
            'Tetra',
            'Molly',
            'Discus',
            'Other'
        ]
    ],
    'Hamster' => [
        'icon' => 'fas fa-paw',
        'breeds' => [
            'Syrian',
            'Dwarf Campbell Russian',
            'Dwarf Winter White',
            'Roborovski',
            'Chinese',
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

if (!isset($_GET['id'])) {
    header("Location: pets.php");
    exit();
}

$pet_id = $_GET['id'];

$stmt = $conn->prepare("SELECT * FROM pets WHERE pet_id = ? AND user_id = ?");
$stmt->bind_param("ii", $pet_id, $_SESSION['user_id']);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();

if (!$pet) {
    header("Location: pets.php");
    exit();
}

if (isset($_POST['update_pet'])) {
    $name = trim($_POST['name']);
    $species = trim($_POST['species']);
    $breed = ($_POST['breed'] === 'Other') ? trim($_POST['other_breed']) : trim($_POST['breed']);
    $birth_date = $_POST['birth_date'];
    $weight = $_POST['weight'];
    $gender = $_POST['gender'];
    
    $stmt = $conn->prepare("UPDATE pets SET name = ?, species = ?, breed = ?, birth_date = ?, weight = ?, gender = ? WHERE pet_id = ? AND user_id = ?");
    $stmt->bind_param("ssssdsis", $name, $species, $breed, $birth_date, $weight, $gender, $pet_id, $_SESSION['user_id']);
    
    if ($stmt->execute()) {
        $success = "Pet information updated successfully!";
        $stmt = $conn->prepare("SELECT * FROM pets WHERE pet_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $pet_id, $_SESSION['user_id']);
        $stmt->execute();
        $pet = $stmt->get_result()->fetch_assoc();
    } else {
        $error = "Error updating pet information. Please try again.";
    }
}
?>

<style>
    .edit-pet-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .pet-icon {
        font-size: 4rem;
        width: 120px;
        height: 120px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
        margin: 0 auto;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4">Edit <?php echo htmlspecialchars($pet['name']); ?></h1>
        <a href="view_pet.php?id=<?php echo $pet_id; ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Pet Profile
        </a>
    </div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $success; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-xl-8 mx-auto">
            <div class="edit-pet-card card">
                <div class="card-body">
                    <div class="text-center mb-4">
                        <div class="pet-icon">
                            <i class="<?php echo $pet_species[$pet['species']]['icon']; ?>"></i>
                        </div>
                    </div>

                    <form method="POST" id="editPetForm">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Pet Name</label>
                                <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($pet['name']); ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Species</label>
                                <select class="form-select" name="species" required>
                                    <?php foreach ($pet_species as $species => $data): ?>
                                        <option value="<?php echo $species; ?>" <?php echo ($pet['species'] === $species) ? 'selected' : ''; ?>>
                                            <?php echo $species; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6" id="breedContainer">
                                <label class="form-label">Breed</label>
                                <select class="form-select" name="breed" id="breedSelect" required>
                                    <option value="">Select Breed</option>
                                    <?php 
                                    if (isset($pet_species[$pet['species']])) {
                                        foreach ($pet_species[$pet['species']]['breeds'] as $breed) {
                                            echo '<option value="' . $breed . '" ' . 
                                                ($pet['breed'] === $breed ? 'selected' : '') . '>' . 
                                                $breed . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                                <div id="otherBreedInput" style="display: none;" class="mt-3">
                                    <input type="text" class="form-control" name="other_breed" placeholder="Enter breed">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Birth Date</label>
                                <input type="date" class="form-control" name="birth_date" value="<?php echo $pet['birth_date']; ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Weight (kg)</label>
                                <input type="number" step="0.01" class="form-control" name="weight" value="<?php echo $pet['weight']; ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Gender</label>
                                <select class="form-select" name="gender" required>
                                    <option value="male" <?php echo ($pet['gender'] === 'male') ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo ($pet['gender'] === 'female') ? 'selected' : ''; ?>>Female</option>
                                    <option value="unknown" <?php echo ($pet['gender'] === 'unknown') ? 'selected' : ''; ?>>Unknown</option>
                                </select>
                            </div>
                        </div>

                        <div class="text-center mt-4">
                            <button type="submit" name="update_pet" class="btn btn-primary btn-lg">
                                <i class="fas fa-save me-2"></i>Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const petBreeds = <?php echo json_encode($pet_species); ?>;

document.addEventListener('DOMContentLoaded', function() {
    const speciesSelect = document.querySelector('select[name="species"]');
    const breedContainer = document.getElementById('breedContainer');
    const editPetForm = document.getElementById('editPetForm');
    
    function updateBreedSelect(selectedSpecies, currentBreed = '') {
        const breeds = petBreeds[selectedSpecies]?.breeds || [];
        
        let breedHTML = `
            <label class="form-label">Breed</label>
            <select class="form-select" name="breed" id="breedSelect" required>
                <option value="">Select Breed</option>
                ${breeds.map(breed => `
                    <option value="${breed}" ${currentBreed === breed ? 'selected' : ''}>
                        ${breed}
                    </option>
                `).join('')}
            </select>
            <div id="otherBreedInput" style="display: none;" class="mt-3">
                <input type="text" class="form-control" name="other_breed" placeholder="Enter breed">
            </div>
        `;
        
        breedContainer.innerHTML = breedHTML;
        
        const breedSelect = document.getElementById('breedSelect');
        const otherBreedInput = document.getElementById('otherBreedInput');
        
        if (breedSelect.value === 'Other') {
            otherBreedInput.style.display = 'block';
            otherBreedInput.querySelector('input').required = true;
            otherBreedInput.querySelector('input').value = currentBreed;
        }
        
        breedSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherBreedInput.style.display = 'block';
                otherBreedInput.querySelector('input').required = true;
            } else {
                otherBreedInput.style.display = 'none';
                otherBreedInput.querySelector('input').required = false;
            }
        });
    }
    
    speciesSelect.addEventListener('change', function() {
        updateBreedSelect(this.value);
    });
    
    updateBreedSelect(speciesSelect.value, '<?php echo $pet['breed']; ?>');
});
</script>

    <?php include '../views/handler.php'; ?>
