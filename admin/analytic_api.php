<?php
session_start();
require_once '../config/database.php';

// Only allow admins
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

// Date range filter
$fromDate = isset($_GET['from']) ? $_GET['from'] : null;
$toDate = isset($_GET['to']) ? $_GET['to'] : null;

$dateFilter = "";
$params = [];
if ($fromDate && $toDate) {
    $dateFilter = " AND datetransac BETWEEN ? AND ? ";
    $params[] = $fromDate;
    $params[] = $toDate;
}

// Total Revenue (sum of amount_paid for Paid invoices)
$stmt = $conn->prepare("SELECT SUM(amount_paid) as totalRevenue FROM billing WHERE status='Paid' $dateFilter");
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$totalRevenue = ($stmt->get_result()->fetch_assoc())['totalRevenue'] ?? 0;
$stmt->close();

// Total Invoices (all invoices)
$stmt = $conn->prepare("SELECT COUNT(*) as totalInvoices FROM billing WHERE 1 $dateFilter");
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$totalInvoices = ($stmt->get_result()->fetch_assoc())['totalInvoices'] ?? 0;
$stmt->close();

// Active Clients (unique pet_owner)
$stmt = $conn->prepare("SELECT COUNT(DISTINCT pet_owner) as activeClients FROM billing WHERE 1 $dateFilter");
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$activeClients = ($stmt->get_result()->fetch_assoc())['activeClients'] ?? 0;
$stmt->close();

// Overdue Invoices (count status=Overdue)
$stmt = $conn->prepare("SELECT COUNT(*) as overdueInvoices FROM billing WHERE status='Overdue' $dateFilter");
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$overdueInvoices = ($stmt->get_result()->fetch_assoc())['overdueInvoices'] ?? 0;
$stmt->close();

// Payment status distribution
$stmt = $conn->prepare("SELECT status, COUNT(*) AS cnt FROM billing WHERE 1 $dateFilter GROUP BY status");
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$ps = $stmt->get_result();
$paymentStatus = ["paid" => 0, "pending" => 0, "overdue" => 0];
while ($row = $ps->fetch_assoc()) {
    $k = strtolower($row['status']);
    if ($k == "paid") $paymentStatus["paid"] += $row['cnt'];
    elseif ($k == "pending") $paymentStatus["pending"] += $row['cnt'];
    elseif ($k == "overdue") $paymentStatus["overdue"] += $row['cnt'];
}
$stmt->close();

// Revenue trend (monthly, weekly, daily)
$trendTypes = ['monthly' => '%Y-%m', 'weekly' => '%Y-%u', 'daily' => '%Y-%m-%d'];
$revenueTrend = [];
foreach ($trendTypes as $trend => $format) {
    $sql = "SELECT DATE_FORMAT(datetransac, '$format') as period, SUM(amount_paid) as revenue
        FROM billing WHERE status='Paid' $dateFilter GROUP BY period ORDER BY period";
    $stmt = $conn->prepare($sql);
    if ($dateFilter) $stmt->bind_param('ss', ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $arr = [];
    while ($row = $res->fetch_assoc()) {
        $arr[] = [
            $trend == 'monthly' ? 'month' : ($trend == 'weekly' ? 'week' : 'day') => $row['period'],
            'revenue' => floatval($row['revenue'])
        ];
    }
    $revenueTrend[$trend] = $arr;
    $stmt->close();
}

// Top clients (by revenue, limit 20)
$sql = "SELECT pet_owner, COUNT(*) AS invoices, SUM(amount_paid) AS totalPaid, MAX(paid_date) AS lastPayment
        FROM billing WHERE status='Paid' $dateFilter GROUP BY pet_owner ORDER BY totalPaid DESC LIMIT 20";
$stmt = $conn->prepare($sql);
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$res = $stmt->get_result();
$topClients = [];
while ($row = $res->fetch_assoc()) {
    $topClients[] = [
        'name' => $row['pet_owner'],
        'invoices' => intval($row['invoices']),
        'totalPaid' => floatval($row['totalPaid']),
        'lastPayment' => $row['lastPayment']
    ];
}
$stmt->close();

// Recent payments (last 20 by paid_date)
$sql = "SELECT t_number, pet_owner, amount_paid, paid_date, status FROM billing 
        WHERE paid_date IS NOT NULL $dateFilter ORDER BY paid_date DESC LIMIT 20";
$stmt = $conn->prepare($sql);
if ($dateFilter) $stmt->bind_param('ss', ...$params);
$stmt->execute();
$res = $stmt->get_result();
$recentPayments = [];
while ($row = $res->fetch_assoc()) {
    $recentPayments[] = [
        'invoice' => $row['t_number'],
        'client' => $row['pet_owner'],
        'amount' => floatval($row['amount_paid']),
        'date' => $row['paid_date'],
        'status' => strtolower($row['status'])
    ];
}
$stmt->close();

echo json_encode([
    "totalRevenue" => floatval($totalRevenue),
    "totalInvoices" => intval($totalInvoices),
    "activeClients" => intval($activeClients),
    "overdueInvoices" => intval($overdueInvoices),
    "paymentStatus" => $paymentStatus,
    "revenueTrend" => $revenueTrend,
    "topClients" => $topClients,
    "recentPayments" => $recentPayments
]);
?>