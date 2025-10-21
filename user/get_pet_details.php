<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if (!isset($_GET['id'])) {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['success' => false, 'message' => 'Pet ID required']);
    exit();
}

$pet_id = $_GET['id'];

// Get pet details
$stmt = $conn->prepare("SELECT * FROM pets WHERE pet_id = ? AND user_id = ?");
$stmt->bind_param("ii", $pet_id, $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('HTTP/1.1 404 Not Found');
    echo json_encode(['success' => false, 'message' => 'Pet not found']);
    exit();
}

$pet = $result->fetch_assoc();

// Return pet details as JSON
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'pet' => [
        'pet_id' => $pet['pet_id'],
        'name' => $pet['name'],
        'species' => $pet['species'],
        'breed' => $pet['breed'],
        'birth_date' => $pet['birth_date'],
        'weight' => $pet['weight'],
        'gender' => $pet['gender']
    ]
]);

$stmt->close();
$conn->close();
?>