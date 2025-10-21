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
    <title>PetCare Admin Billing Analytics</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="../assets/analytic.css">

</head>
<body>
    <div class="container">
        <div class="page-title">
            <h1><i class="fas fa-chart-line"></i> Billing Analytics</h1>
            <div class="date-range">
                <input type="text" id="dateFrom" placeholder="From Date">
                <input type="text" id="dateTo" placeholder="To Date">
                <button id="applyDateRange">Apply</button>
            </div>
        </div>

        <div class="analytics-grid">
            <div class="analytics-card">
                <div class="analytics-card-header">
                    <div class="analytics-card-title">Total Revenue</div>
                    <div class="analytics-card-icon icon-revenue">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                </div>
                <div class="analytics-card-value" id="totalRevenue">₱125,430.75</div>
                <div class="analytics-card-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="revenueGrowth">12.5%</span> from last period
                </div>
                <div class="progress-bar">
                    <div class="progress-fill progress-revenue" style="width: 75%"></div>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-card-header">
                    <div class="analytics-card-title">Total Invoices</div>
                    <div class="analytics-card-icon icon-invoices">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                </div>
                <div class="analytics-card-value" id="totalInvoices">342</div>
                <div class="analytics-card-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="invoicesGrowth">8.2%</span> from last period
                </div>
                <div class="progress-bar">
                    <div class="progress-fill progress-invoices" style="width: 60%"></div>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-card-header">
                    <div class="analytics-card-title">Active Clients</div>
                    <div class="analytics-card-icon icon-clients">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="analytics-card-value" id="activeClients">87</div>
                <div class="analytics-card-change positive">
                    <i class="fas fa-arrow-up"></i> <span id="clientsGrowth">5.7%</span> from last period
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" style="background: var(--info); width: 45%"></div>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-card-header">
                    <div class="analytics-card-title">Overdue Invoices</div>
                    <div class="analytics-card-icon icon-overdue">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                </div>
                <div class="analytics-card-value" id="overdueInvoices">23</div>
                <div class="analytics-card-change negative">
                    <i class="fas fa-arrow-up"></i> <span id="overdueGrowth">3.2%</span> from last period
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" style="background: var(--danger); width: 30%"></div>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title">Revenue Trend</div>
                    <div>
                        <select id="revenueChartType">
                            <option value="monthly">Monthly</option>
                            <option value="weekly">Weekly</option>
                            <option value="daily">Daily</option>
                        </select>
                    </div>
                </div>
                <div class="chart-container">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title">Payment Status Distribution</div>
                </div>
                <div class="chart-container">
                    <canvas id="paymentStatusChart"></canvas>
                </div>
            </div>
        </div>

        <div class="tables-grid">
            <div class="table-card">
                <div class="table-header">
                    <div class="table-title">Top Clients by Revenue</div>
                </div>
                <div class="table-container">
                    <table class="top-clients-table">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Invoices</th>
                                <th>Total Paid</th>
                                <th>Last Payment</th>
                            </tr>
                        </thead>
                        <tbody id="topClientsTable">
                            <!-- JS will populate this -->
                        </tbody>
                    </table>
                </div>
                <div class="pagination-container">
                    <button id="clientsPrevBtn" class="pagination-btn" disabled>
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span id="clientsPageInfo" class="page-info">Page 1 of 1</span>
                    <button id="clientsNextBtn" class="pagination-btn">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>

            <div class="table-card">
                <div class="table-header">
                    <div class="table-title">Recent Payments</div>
                </div>
                <div class="table-container">
                    <table class="recent-payments-table">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Client</th>
                                <th>Amount</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="recentPaymentsTable">
                            <!-- JS will populate this -->
                        </tbody>
                    </table>
                </div>
                <div class="pagination-container">
                    <button id="paymentsPrevBtn" class="pagination-btn" disabled>
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span id="paymentsPageInfo" class="page-info">Page 1 of 1</span>
                    <button id="paymentsNextBtn" class="pagination-btn">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="../assets/analytic.js"></script>

    <?php include '../views/handler.php'; ?>
</body>
</html>