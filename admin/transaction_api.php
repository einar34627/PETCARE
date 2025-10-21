<?php
require_once '../config/database.php';
header('Content-Type: application/json');

// Get the current and previous month/year
$now = new DateTime();
$thisMonth = $now->format('m');
$thisYear = $now->format('Y');
$prevMonthObj = new DateTime();
$prevMonthObj->modify('-1 month');
$prevMonth = $prevMonthObj->format('m');
$prevYear = $prevMonthObj->format('Y');

// Helper: Get all transactions from billing (no join to pharmacy)
function get_transactions($conn, $month = null, $year = null) {
    $sql = "SELECT 
                billing_id,
                transactionID,
                t_number,
                pet_owner,
                medicine_name,
                quantity,
                price,
                datetransac,
                status,
                amount_paid,
                paid_date
            FROM billing";
    if ($month && $year) {
        // Filter by paid_date (if exists), fallback to datetransac if not paid
        $sql .= " WHERE (
            (paid_date IS NOT NULL AND MONTH(paid_date) = $month AND YEAR(paid_date) = $year)
            OR
            (paid_date IS NULL AND MONTH(datetransac) = $month AND YEAR(datetransac) = $year)
        )";
    }
    $sql .= " ORDER BY datetransac DESC";
    $result = $conn->query($sql);

    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = [
            'billing_id'    => $row['billing_id'],
            'transactionID' => $row['transactionID'],
            't_number'      => $row['t_number'],
            'pet_owner'     => $row['pet_owner'],
            'medicine_name' => $row['medicine_name'],
            'quantity'      => $row['quantity'],
            'price'         => $row['price'],
            'datetransac'   => $row['datetransac'],
            'status'        => $row['status'],
            'amount_paid'   => $row['amount_paid'],
            'paid_date'     => $row['paid_date']
        ];
    }
    return $transactions;
}

// API: return both current and previous month for stats
echo json_encode([
    "current" => get_transactions($conn), // all for rendering and stats
    "previous" => get_transactions($conn, $prevMonth, $prevYear) // for growth comparison
]);
?>