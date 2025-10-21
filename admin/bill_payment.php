<?php
require_once '../config/database.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);

$transactionID = $data['transactionID'] ?? null;
$paymentAmount = $data['payment_amount'] ?? null;

if (!$transactionID || !$paymentAmount || $paymentAmount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid input.']);
    exit;
}

// Check if billing record exists
$stmt = $conn->prepare("SELECT billing_id, amount_paid, price, status, t_number, pet_owner, medicine_name, quantity, datetransac FROM billing WHERE transactionID = ?");
$stmt->bind_param("i", $transactionID);
$stmt->execute();
$result = $stmt->get_result();

date_default_timezone_set('Asia/Manila');
$now = date('Y-m-d H:i:s');

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Billing record not found.']);
    exit;
} else {
    $row = $result->fetch_assoc();
    $billing_id = $row['billing_id'];
    $total = (float)$row['price'];
    $old_status = $row['status'];

    // Block further payment if already Paid
    if ($old_status === 'Paid') {
        echo json_encode(['success' => false, 'message' => 'Invoice already fully paid.']);
        exit;
    }

    // Admin is validating payment, set amount_paid to the provided paymentAmount (not adding)
    $new_paid = (float)$paymentAmount;

    // Determine new status
    $new_status = ($new_paid >= $total) ? 'Paid' : (($new_paid > 0) ? 'Partial' : 'Pending');
    $paid_date = ($new_status === 'Paid') ? $now : null;

    // Only update paid_date if status is 'Paid'
    $query = "UPDATE billing SET amount_paid = ?, status = ?, paid_date = ? WHERE transactionID = ?";

    $stmt2 = $conn->prepare($query);
    if (!$stmt2) {
        echo json_encode(['success' => false, 'message' => 'Update prepare failed: ' . $conn->error]);
        exit;
    }
    $stmt2->bind_param("dssi", $new_paid, $new_status, $paid_date, $transactionID);

    if ($stmt2->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $stmt2->error]);
    }
}
?>