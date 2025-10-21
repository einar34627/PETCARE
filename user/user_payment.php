<?php
require_once '../config/database.php';
header('Content-Type: application/json');

session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

$billing_id = $data['billing_id'] ?? null;
$paymentAmount = $data['payment_amount'] ?? null;
$user_id = $_SESSION['user_id'];

if (!$billing_id || !$paymentAmount || $paymentAmount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid input.']);
    exit;
}

$stmt = $conn->prepare("SELECT amount_paid, user_id FROM billing WHERE billing_id = ?");
$stmt->bind_param("i", $billing_id);
$stmt->execute();
$result = $stmt->get_result();

date_default_timezone_set('Asia/Manila');
$now = date('Y-m-d H:i:s');

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'No billing record found. Please contact admin.']);
    exit;
} else {
    $row = $result->fetch_assoc();

    if ($row['user_id'] != $user_id) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized: not your billing.']);
        exit;
    }

    $current_amount_paid = (float)$row['amount_paid'];
    $new_paid = $current_amount_paid + (float)$paymentAmount;

    $query = "UPDATE billing SET amount_paid = ?, paid_date = ? WHERE billing_id = ?";
    $stmt2 = $conn->prepare($query);
    if (!$stmt2) {
        echo json_encode(['success' => false, 'message' => 'Update prepare failed: ' . $conn->error]);
        exit;
    }
    $stmt2->bind_param('dsi', $new_paid, $now, $billing_id);

    if ($stmt2->execute()) {
        echo json_encode(['success' => true, 'message' => 'Payment updated.', 'amount_paid' => $new_paid, 'paid_date' => $now]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $stmt2->error]);
    }
    exit;
}
?>