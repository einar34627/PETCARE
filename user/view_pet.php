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

$stmt = $conn->prepare("
    SELECT p.*, 
           COUNT(DISTINCT v.vaccination_id) as vaccination_count,
           COUNT(DISTINCT m.record_id) as medical_count,
           COUNT(DISTINCT a.appointment_id) as appointment_count,
           (SELECT COUNT(*) FROM appointments WHERE pet_id = p.pet_id AND status = 'scheduled') as pending_appointments
    FROM pets p
    LEFT JOIN vaccinations v ON p.pet_id = v.pet_id
    LEFT JOIN medical_records m ON p.pet_id = m.pet_id
    LEFT JOIN appointments a ON p.pet_id = a.pet_id
    WHERE p.pet_id = ? AND p.user_id = ?
    GROUP BY p.pet_id
");
$stmt->bind_param("ii", $pet_id, $_SESSION['user_id']);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();

if (!$pet) {
    header("Location: pets.php");
    exit();
}

$birthDate = new DateTime($pet['birth_date']);
$today = new DateTime();
$age = $birthDate->diff($today);

$stmt = $conn->prepare("
    SELECT * FROM vaccinations 
    WHERE pet_id = ? 
    ORDER BY date_given DESC LIMIT 5
");
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$vaccinations = $stmt->get_result();

$stmt = $conn->prepare("
    SELECT * FROM medical_records 
    WHERE pet_id = ? 
    ORDER BY visit_date DESC LIMIT 5
");
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$medical_records = $stmt->get_result();

$stmt = $conn->prepare("
    SELECT * FROM appointments 
    WHERE pet_id = ? AND status = 'scheduled' 
    ORDER BY appointment_date ASC LIMIT 5
");
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$appointments = $stmt->get_result();
?>

<style>
    .pet-profile-card {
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
    .stat-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s;
    }
    .stat-card:hover {
        transform: translateY(-5px);
    }
    .timeline {
        position: relative;
        padding-left: 3rem;
    }
    .timeline::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 2px;
        background: #e3e6f0;
    }
    .timeline-item {
        position: relative;
        margin-bottom: 2rem;
    }
    .timeline-item::before {
        content: '';
        position: absolute;
        left: -3rem;
        top: 0.25rem;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        background: #4e73df;
    }
    .badge-custom {
        padding: 0.5rem 1rem;
        border-radius: 10px;
    }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="mt-4"><?php echo htmlspecialchars($pet['name']); ?>'s Profile</h1>
        <div>
            <a href="appointments.php?pet_id=<?php echo $pet['pet_id']; ?>" class="btn btn-primary me-2">
                <i class="fas fa-calendar-plus me-2"></i>Schedule Appointment
            </a>
            <a href="edit_pet.php?id=<?php echo $pet['pet_id']; ?>" class="btn btn-warning">
                <i class="fas fa-edit me-2"></i>Edit Pet
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-4">
            <div class="pet-profile-card card mb-4">
                <div class="card-body text-center">
                    <div class="pet-icon mb-3">
                        <i class="<?php echo $pet_species[$pet['species']]['icon']; ?>"></i>
                    </div>
                    <h4 class="mb-1"><?php echo htmlspecialchars($pet['name']); ?></h4>
                    <p class="text-muted mb-3"><?php echo htmlspecialchars($pet['species']); ?></p>
                    
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <div class="stat-card card py-2">
                                <div class="card-body">
                                    <h6 class="text-muted mb-1">Age</h6>
                                    <h5 class="mb-0">
                                        <?php 
                                        if ($age->y > 0) {
                                            echo $age->y . ' year' . ($age->y > 1 ? 's' : '');
                                        } elseif ($age->m > 0) {
                                            echo $age->m . ' month' . ($age->m > 1 ? 's' : '');
                                        } else {
                                            echo $age->d . ' day' . ($age->d > 1 ? 's' : '');
                                        }
                                        ?>
                                    </h5>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card card py-2">
                                <div class="card-body">
                                    <h6 class="text-muted mb-1">Weight</h6>
                                    <h5 class="mb-0"><?php echo $pet['weight']; ?> kg</h5>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card card py-2">
                                <div class="card-body">
                                    <h6 class="text-muted mb-1">Medical Records</h6>
                                    <h5 class="mb-0"><?php echo $pet['medical_count']; ?></h5>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="stat-card card py-2">
                                <div class="card-body">
                                    <h6 class="text-muted mb-1">Vaccinations</h6>
                                    <h5 class="mb-0"><?php echo $pet['vaccination_count']; ?></h5>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-start">
                        <p><strong>Breed:</strong> <?php echo htmlspecialchars($pet['breed']); ?></p>
                        <p><strong>Gender:</strong> <?php echo ucfirst($pet['gender']); ?></p>
                        <p><strong>Birth Date:</strong> <?php echo date('M d, Y', strtotime($pet['birth_date'])); ?></p>
                        <p><strong>Pending Appointments:</strong> <?php echo $pet['pending_appointments']; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <i class="fas fa-calendar me-1"></i>
                    Upcoming Appointments
                </div>
                <div class="card-body">
                    <?php if ($appointments->num_rows > 0): ?>
                        <div class="timeline">
                            <?php while ($appointment = $appointments->fetch_assoc()): ?>
                                <div class="timeline-item">
                                    <div class="card">
                                        <div class="card-body">
                                            <h6 class="card-title">
                                                <?php echo date('M d, Y h:i A', strtotime($appointment['appointment_date'])); ?>
                                            </h6>
                                            <p class="card-text">
                                                <span class="badge bg-primary badge-custom">
                                                    <?php echo ucfirst($appointment['appointment_type']); ?>
                                                </span>
                                            </p>
                                            <?php if ($appointment['notes']): ?>
                                                <p class="card-text text-muted"><?php echo htmlspecialchars($appointment['notes']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted">No upcoming appointments</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <i class="fas fa-syringe me-1"></i>
                    Recent Vaccinations
                </div>
                <div class="card-body">
                    <?php if ($vaccinations->num_rows > 0): ?>
                        <div class="timeline">
                            <?php while ($vaccination = $vaccinations->fetch_assoc()): ?>
                                <div class="timeline-item">
                                    <div class="card">
                                        <div class="card-body">
                                            <h6 class="card-title"><?php echo htmlspecialchars($vaccination['vaccine_name']); ?></h6>
                                            <p class="text-muted mb-1">
                                                Given on: <?php echo date('M d, Y', strtotime($vaccination['date_given'])); ?>
                                            </p>
                                            <p class="text-muted mb-1">
                                                Next due: <?php echo date('M d, Y', strtotime($vaccination['next_due_date'])); ?>
                                            </p>
                                            <p class="text-muted mb-0">
                                                Vet: Dr. <?php echo htmlspecialchars($vaccination['vet_name']); ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted">No vaccination records found</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <i class="fas fa-notes-medical me-1"></i>
                    Recent Medical Records
                </div>
                <div class="card-body">
                    <?php if ($medical_records->num_rows > 0): ?>
                        <div class="timeline">
                            <?php while ($record = $medical_records->fetch_assoc()): ?>
                                <div class="timeline-item">
                                    <div class="card">
                                        <div class="card-body">
                                            <h6 class="card-title">Visit on <?php echo date('M d, Y', strtotime($record['visit_date'])); ?></h6>
                                            <p class="text-muted mb-1"><strong>Diagnosis:</strong></p>
                                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($record['diagnosis'])); ?></p>
                                            <p class="text-muted mb-1"><strong>Treatment:</strong></p>
                                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($record['treatment'])); ?></p>
                                            <p class="text-muted mb-0">
                                                Vet: Dr. <?php echo htmlspecialchars($record['vet_name']); ?>
                                            </p>
                                            <?php if ($record['next_visit_date']): ?>
                                                <div class="mt-2">
                                                    <span class="badge bg-info badge-custom">
                                                        Next Visit: <?php echo date('M d, Y', strtotime($record['next_visit_date'])); ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted">No medical records found</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
