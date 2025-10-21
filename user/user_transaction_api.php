<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}
$user_id = $_SESSION['user_id'];

// For services modal
if (isset($_GET['transactionID'])) {
    $transactionID = $_GET['transactionID'];
    $sql = "SELECT transactionID, t_number, medicine_name, quantity, price FROM billing WHERE transactionID = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $transactionID, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $services = [];
    while ($row = $result->fetch_assoc()) {
        $services[] = $row;
    }
    header('Content-Type: application/json');
    echo json_encode($services);
    exit();
}

// Otherwise fetch all billing for UI
$search = isset($_GET['search']) ? $_GET['search'] : '';
$searchSql = '';
$searchParam = '';
if ($search) {
    $searchSql = " AND (t_number LIKE ? OR medicine_name LIKE ?)";
    $searchParam = '%' . $search . '%';
}

// ----- UPDATED SORT: Pending/For Confirmation first, then latest -----
$sql = "SELECT billing_id, transactionID, t_number, medicine_name, quantity, price, datetransac, amount_paid, status, paid_date 
    FROM billing WHERE user_id = ? $searchSql 
    ORDER BY (status='Pending' OR status='For Confirmation') DESC, datetransac DESC";

if ($search) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $user_id, $searchParam, $searchParam);
} else {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $user_id);
}
$stmt->execute();
$result = $stmt->get_result();
$transactions = [];
while ($row = $result->fetch_assoc()) {
    // Default status logic
    if ($row['status'] === null) {
        $row['status'] = 'Pending';
        $row['amount_paid'] = 0;
        $row['paid_date'] = null;
    }
    // If status is "For Confirmation" (user has paid but not yet approved by admin)
    // you may want to display "Pending" or "For Confirmation" in UI logic
    $transactions[] = $row;
}
header('Content-Type: application/json');
echo json_encode($transactions);
?>