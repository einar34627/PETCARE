<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
include 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>PetCare Admin Billing</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/billing.css">
</head>
<body>
    <div class="container">
        <div class="dashboard">
            <div class="card" id="cardTotalInvoices">
                <div class="card-header">
                    <div class="card-icon"><i class="fas fa-file-invoice"></i></div>
                    <span class="card-title">Total Invoices</span>
                </div>
                <div class="summary-value" id="totalInvoices">0</div>
                <div class="summary-label">All Invoices</div>
                <div class="summary-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="invoicesGrowth">0%</span> from last month
                </div>
            </div>
            <div class="card" id="cardTotalRevenue">
                <div class="card-header">
                    <div class="card-icon"><i class="fas fa-dollar-sign"></i></div>
                    <span class="card-title">Total Revenue</span>
                </div>
                <div class="summary-value" id="totalRevenue">₱0.00</div>
                <div class="summary-label">All Time</div>
                <div class="summary-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="revenueGrowth">0%</span> from last month
                </div>
            </div>
            <div class="card" id="cardOutstanding">
                <div class="card-header">
                    <div class="card-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    <span class="card-title">Outstanding</span>
                </div>
                <div class="summary-value" id="totalOutstanding">₱0.00</div>
                <div class="summary-label">Pending Payments</div>
                <div class="summary-change negative">
                    <i class="fas fa-exclamation-circle"></i> <span id="overdueCount">0</span> invoices overdue
                </div>
            </div>
            <div class="card" id="cardThisMonth">
                <div class="card-header">
                    <div class="card-icon"><i class="fas fa-calendar-check"></i></div>
                    <span class="card-title">This Month</span>
                </div>
                <div class="summary-value" id="monthRevenue">₱0.00</div>
                <div class="summary-label">Current Month Revenue</div>
                <div class="summary-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="monthGrowth">0%</span> from last month
                </div>
            </div>
        </div>
        <div class="main-content">
            <div class="table-card">
                <div class="card-header" style="margin-bottom:2px; justify-content:space-between;">
                    <span class="card-title"><i class="fas fa-list"></i> Recent Invoices</span>
                    <div class="search-bar">
                        <input type="text" id="invoiceSearchInput" placeholder="Search..." autocomplete="off" />
                        <button id="searchBtn" type="button" style="background:none;border:none;padding:0;cursor:pointer;">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                <div class="table-container">
                    <div class="table-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Client</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody id="invoiceTableBody">
                                <!-- JS will render rows here -->
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination-container" id="paginationContainer"></div>
                </div>
            </div>
            <div class="invoice-details" id="invoiceDetails">
                <div class="no-invoice">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <h3>Select an invoice to view details</h3>
                    <p>Click on any invoice from the list to see the full details and validate payment</p>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-bg" id="serviceModalBg">
        <div class="modal">
            <span class="modal-close" id="serviceModalClose">&times;</span>
            <div class="modal-header" style="font-size: 1.5rem;">
                <i class="fas fa-paw"></i>
                <span style="font-weight:600;">Services Rendered</span>
            </div>
            <div class="table-responsive modal-body-content">
                <table class="service-modal-table" id="serviceModalTable">
                    <thead>
                        <tr>
                            <th>Medicine</th>
                            <th>Qty</th>
                            <th>Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Dynamic -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="modal-bg" id="paymentModalBg">
        <div class="modal payment-modal">
            <span id="paymentModalClose" class="modal-close">&times;</span>
            <form id="paymentModalForm">
                <label for="paymentAmount" style="font-weight:600;">Payment Amount</label>
                <input type="number" id="paymentAmount" name="paymentAmount" min="0" step="0.01" required>
                <button type="submit" class="btn btn-primary" style="margin-top:1rem;">
                    <span style="margin-right:6px;display:inline-flex;align-items:center;justify-content:center;">
                        <i class="fas fa-circle-check"></i>
                    </span>
                    Record Payment
                </button>
            </form>
        </div>
    </div>
    <div class="toast" id="toast" style="display:none;">
        <span class="toast-icon"><i class="fas fa-circle-check"></i></span>
        <span class="toast-msg" id="toastMsg"></span>
    </div>
    <script src="../assets/billing.js"></script>
    <?php include '../views/handler.php'; ?>
</body>
</html>