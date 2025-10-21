<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];

// Get username for this user
$user_stmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
$user_stmt->bind_param('i', $user_id);
$user_stmt->execute();
$user_stmt->bind_result($username);
$user_stmt->fetch();
$user_stmt->close();

// Fetch transaction details for this user only
$transactionID = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$transactionID) {
    echo json_encode(null);
    exit;
}


$stmt = $conn->prepare("SELECT 
    p.transactionID,
    p.t_number,
    p.medicine_name,
    p.quantity,
    p.price,
    p.datetransac,
    b.status,
    b.amount_paid,
    b.paid_date
FROM pharmacy p
LEFT JOIN billing b ON p.transactionID = b.transactionID
WHERE p.transactionID = ? AND p.user_id = ?");
$stmt->bind_param('ii', $transactionID, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    if ($row['status'] === null) {
        $row['status'] = 'Pending';
        $row['amount_paid'] = 0;
        $row['paid_date'] = null;
    }
    echo json_encode($row);
} else {
    echo json_encode(null);
}
