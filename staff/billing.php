<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header("Location: ../views/header.php");
    exit();
}
include 'header.php';
?>
<style>
    @import url('../assets/billing.css');
    .charts-wrapper { display:grid; grid-template-columns: repeat(2, minmax(340px, 1fr)); gap:16px; margin-top:16px; }
    .chart-card { background:#fff; border:1px solid #e5eaf2; border-radius:12px; padding:16px; min-width:340px; }
    .chart-card .chart-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
    .chart-card .chart-title { font-weight:600; }
    .page-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
    .page-header .title { font-weight:700; font-size:1.2rem; }
    .page-header .search { display:flex; gap:8px; align-items:center; }
    .page-header input { padding:8px 12px; border:1px solid #e5eaf2; border-radius:8px; }
    /* Toggle buttons */
    .view-toggle { display:flex; gap:8px; align-items:center; margin: 10px 0 6px 0; }
    .btn-toggle { padding:8px 14px; border-radius:8px; border:1px solid #4e73df; color:#2b3a67; background:#fff; cursor:pointer; }
    .btn-toggle.active { background:#4e73df; color:#fff; }
    /* Two-per-row for dashboard */
    .dashboard { display:grid; grid-template-columns: repeat(2, minmax(340px, 1fr)); gap:16px; }
    /* Sidebar color override for staff pages */
    .sidebar { background:#4e73df !important; }
    /* Remove previous page background so only sidebar uses #4e73df */
    .staff-billing-container { }
</style>
<div class="container">
    <div class="view-toggle">
        <a href="#" id="btnBilling" class="btn-toggle active">Billing</a>
        <a href="#" id="btnAnalytics" class="btn-toggle">Analytics</a>
    </div>
    <div class="dashboard">
        <div class="card" id="cardTotalInvoices">
            <div class="card-header">
                <div class="card-icon"><i class="fas fa-file-invoice"></i></div>
                <span class="card-title">Total Invoices</span>
            </div>
            <div class="summary-value" id="totalInvoices">0</div>
            <div class="summary-label">All Invoices</div>
            <div class="summary-change"><span id="invoicesGrowth">0%</span> from last month</div>
        </div>
        <div class="card" id="cardTotalRevenue">
            <div class="card-header">
                <div class="card-icon"><i class="fas fa-dollar-sign"></i></div>
                <span class="card-title">Total Revenue</span>
            </div>
            <div class="summary-value" id="totalRevenue">₱0.00</div>
            <div class="summary-label">All Time</div>
            <div class="summary-change"><span id="revenueGrowth">0%</span> from last month</div>
        </div>
        <div class="card" id="cardOutstanding">
            <div class="card-header">
                <div class="card-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                <span class="card-title">Outstanding</span>
            </div>
            <div class="summary-value" id="totalOutstanding">₱0.00</div>
            <div class="summary-label">Pending Payments</div>
            <div class="summary-change"><span id="overdueCount">0</span> invoices overdue</div>
        </div>
        <div class="card" id="cardThisMonth">
            <div class="card-header">
                <div class="card-icon"><i class="fas fa-calendar-check"></i></div>
                <span class="card-title">This Month</span>
            </div>
            <div class="summary-value" id="monthRevenue">₱0.00</div>
            <div class="summary-label">Current Month Revenue</div>
            <div class="summary-change"><span id="monthGrowth">0%</span> from last month</div>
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
                        <tbody id="invoiceTableBody"></tbody>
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
        <div class="charts-wrapper">
            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title"><i class="fas fa-chart-line"></i> Revenue Trend</div>
                    <select id="revenueChartType">
                        <option value="monthly">Monthly</option>
                        <option value="weekly">Weekly</option>
                        <option value="daily">Daily</option>
                    </select>
                </div>
                <canvas id="revenueChart"></canvas>
            </div>
            <div class="chart-card">
                <div class="chart-header">
                    <div class="chart-title"><i class="fas fa-chart-pie"></i> Payment Status</div>
                </div>
                <canvas id="paymentStatusChart"></canvas>
            </div>
        </div>
    </div>
</div>
<div class="toast" id="toast" style="display:none;">
    <span class="toast-icon"><i class="fas fa-circle-check"></i></span>
    <span class="toast-msg" id="toastMsg"></span>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    let transactionsCurrent = [];
    let transactionsPrev = [];

    function peso(n){ return '₱' + (Number(n||0).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2})); }

    function computeStats() {
        const totalInvoices = transactionsCurrent.length;
        const totalRevenue = transactionsCurrent.reduce((s,t)=> s + Number(t.amount_paid||0), 0);
        const outstanding = transactionsCurrent.filter(t => (t.status||'').toLowerCase() !== 'paid').reduce((s,t)=> s + Number(t.price||0), 0);
        const overdueCount = transactionsCurrent.filter(t => (t.status||'').toLowerCase() === 'overdue').length;

        const prevRevenue = transactionsPrev.reduce((s,t)=> s + Number(t.amount_paid||0), 0);
        const revenueGrowth = prevRevenue ? (((totalRevenue - prevRevenue)/prevRevenue)*100) : 0;
        const invoicesGrowth = transactionsPrev.length ? (((totalInvoices - transactionsPrev.length)/transactionsPrev.length)*100) : 0;

        const now = new Date();
        const m = now.getMonth();
        const y = now.getFullYear();
        const monthRevenue = transactionsCurrent.reduce((s,t)=>{
            const d = new Date(t.paid_date || t.datetransac);
            return (d.getMonth()===m && d.getFullYear()===y) ? s + Number(t.amount_paid||0) : s;
        }, 0);
        const prevMonthRevenue = transactionsPrev.reduce((s,t)=> s + Number(t.amount_paid||0), 0);
        const monthGrowth = prevMonthRevenue ? (((monthRevenue - prevMonthRevenue)/prevMonthRevenue)*100) : 0;

        document.getElementById('totalInvoices').textContent = totalInvoices;
        document.getElementById('totalRevenue').textContent = peso(totalRevenue);
        document.getElementById('totalOutstanding').textContent = peso(outstanding);
        document.getElementById('overdueCount').textContent = overdueCount;
        document.getElementById('invoicesGrowth').textContent = (invoicesGrowth).toFixed(1) + '%';
        document.getElementById('revenueGrowth').textContent = (revenueGrowth).toFixed(1) + '%';
        document.getElementById('monthRevenue').textContent = peso(monthRevenue);
        document.getElementById('monthGrowth').textContent = (monthGrowth).toFixed(1) + '%';
    }

    function renderTable(data){
        const tbody = document.getElementById('invoiceTableBody');
        tbody.innerHTML = '';
        data.forEach((t, idx) => {
            const status = (t.status || 'Pending').toLowerCase();
            let badgeClass = 'status-pending';
            if (status === 'paid') badgeClass = 'status-paid';
            else if (status === 'overdue') badgeClass = 'status-overdue';
            else if (status === 'partial') badgeClass = 'status-partial';
            const dateStr = t.datetransac || t.paid_date || '';
            const formattedDate = dateStr ? new Date(dateStr).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
            const tr = document.createElement('tr');
            tr.className = 'invoice-row';
            tr.setAttribute('data-idx', idx);
            tr.innerHTML = `
                <td class="invoice-cell">${t.t_number || t.transactionID || t.billing_id || ''}</td>
                <td class="invoice-cell">${t.pet_owner || ''}</td>
                <td class="invoice-cell">${peso(t.price)}</td>
                <td class="invoice-cell"><span class="status-badge ${badgeClass}">${(status.charAt(0).toUpperCase() + status.slice(1))}</span></td>
                <td class="invoice-cell">${formattedDate}</td>
            `;
            tbody.appendChild(tr);
        });
        attachInvoiceRowListeners();
    }

    function attachInvoiceRowListeners(){
        document.querySelectorAll('.invoice-row').forEach(row => {
            row.addEventListener('click', function(){
                document.querySelectorAll('.invoice-row').forEach(r=> r.classList.remove('selected'));
                this.classList.add('selected');
                const idx = parseInt(this.getAttribute('data-idx'),10);
                renderInvoiceDetails(transactionsCurrent[idx]);
            });
        });
    }

    function renderInvoiceDetails(inv){
        const container = document.getElementById('invoiceDetails');
        if (!inv){
            container.innerHTML = `
                <div class="no-invoice">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <h3>Select an invoice to view details</h3>
                    <p>Click on any invoice from the list to see the full details and validate payment</p>
                </div>
            `;
            return;
        }
        const status = (inv.status || 'Pending').toLowerCase();
        let badgeClass = 'status-pending';
        if (status === 'paid') badgeClass = 'status-paid';
        else if (status === 'overdue') badgeClass = 'status-overdue';
        else if (status === 'partial') badgeClass = 'status-partial';

        const dateStr = inv.datetransac || inv.paid_date || '';
        const formattedDate = dateStr ? new Date(dateStr).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';

        const subtotal = Number(inv.price || 0);
        const tax = subtotal * 0.12;
        const total = subtotal + tax;
        const paid = Number(inv.amount_paid || 0);
        const balance = Math.max(total - paid, 0);

        container.innerHTML = `
            <div class="invoice-header">
                <div>
                    <h3 style="font-size:2rem;font-weight:600;letter-spacing:1px;">INVOICE DETAILS</h3>
                    <p style="font-size:1.1rem;"><strong>${inv.t_number || inv.transactionID || ''}</strong> - <span class="status-badge ${badgeClass}">${status.charAt(0).toUpperCase() + status.slice(1)}</span></p>
                </div>
                <div style="text-align:right;">
                    <p><strong>Date:</strong> ${formattedDate}</p>
                </div>
            </div>
            <div class="invoice-content">
                <div class="invoice-info">
                    <div class="invoice-info-sep">
                        <div class="section-title">Bill To:</div>
                        <p style="font-weight:700;font-size:1.1rem;">${inv.pet_owner || ''}</p>
                    </div>
                </div>
                <div class="payment-summary">
                    <div class="summary-row"><span>Subtotal:</span><span>${peso(subtotal)}</span></div>
                    <div class="summary-row"><span>Tax (12%):</span><span>${peso(tax)}</span></div>
                    <div class="summary-row total-row"><span>Total:</span><span>${peso(total)}</span></div>
                    <div class="summary-row"><span>Amount Paid:</span><span>${peso(paid)}</span></div>
                    <div class="summary-row total-row"><span>Balance Due:</span><span class="balance-due">${peso(balance)}</span></div>
                </div>
            </div>
        `;
    }

    function filterSearch(){
        const q = document.getElementById('invoiceSearchInput').value.toLowerCase();
        const filtered = transactionsCurrent.filter(t => {
            return (String(t.transactionID||'').toLowerCase().includes(q) ||
                    String(t.pet_owner||'').toLowerCase().includes(q) ||
                    String(t.status||'').toLowerCase().includes(q));
        });
        renderTable(filtered);
        renderInvoiceDetails(null);
    }

    document.getElementById('searchBtn').addEventListener('click', filterSearch);
    document.getElementById('invoiceSearchInput').addEventListener('keyup', filterSearch);

    let revenueChart, statusChart;
    function buildCharts(){
        const ctx1 = document.getElementById('revenueChart');
        const byDate = {};
        transactionsCurrent.forEach(t => {
            const d = (t.paid_date || t.datetransac || '').slice(0,10);
            if (!d) return;
            byDate[d] = (byDate[d]||0) + Number(t.amount_paid||0);
        });
        const labels = Object.keys(byDate).sort();
        const values = labels.map(d => byDate[d]);
        if (revenueChart) revenueChart.destroy();
        revenueChart = new Chart(ctx1, {
            type: 'line',
            data: { labels, datasets: [{ label: 'Revenue', data: values, borderColor: '#7b95ed', backgroundColor: 'rgba(123,149,237,0.2)' }] },
            options: { responsive:true, plugins:{ legend:{ display:false } } }
        });

        const statuses = transactionsCurrent.reduce((acc,t)=>{ const s=(t.status||'Unknown'); acc[s]=(acc[s]||0)+1; return acc; },{});
        const sLabels = Object.keys(statuses);
        const sValues = sLabels.map(k=>statuses[k]);
        if (statusChart) statusChart.destroy();
        statusChart = new Chart(document.getElementById('paymentStatusChart'), {
            type: 'doughnut',
            data: { labels: sLabels, datasets: [{ data: sValues, backgroundColor: ['#7b95ed','#74d474','#d77474','#9f8efb','#f3c969'] }] },
            options: { responsive:true, plugins:{ legend:{ position:'bottom' } } }
        });
    }

    function loadData(){
        fetch('../admin/transaction_api.php')
            .then(r=>r.json())
            .then(data=>{
                transactionsCurrent = data.current || [];
                transactionsPrev = data.previous || [];
                computeStats();
                renderTable(transactionsCurrent);
                renderInvoiceDetails(null);
                buildCharts();
            });
    }

    document.getElementById('revenueChartType').addEventListener('change', buildCharts);
    loadData();
    setInterval(loadData, 10000);

    function initToggle() {
        const chartsWrapper = document.querySelector('.charts-wrapper');
        const tableCard = document.querySelector('.table-card');
        const dashboard = document.querySelector('.dashboard');
        const invoiceDetails = document.getElementById('invoiceDetails');
        const btnBilling = document.getElementById('btnBilling');
        const btnAnalytics = document.getElementById('btnAnalytics');

        // Default: Billing view
        chartsWrapper.style.display = 'none';
        tableCard.style.display = 'block';
        dashboard.style.display = 'grid';
        invoiceDetails.style.display = 'flex';
        btnBilling.classList.add('active');
        btnAnalytics.classList.remove('active');

        btnBilling.addEventListener('click', function(e){
            e.preventDefault();
            chartsWrapper.style.display = 'none';
            tableCard.style.display = 'block';
            dashboard.style.display = 'grid';
            invoiceDetails.style.display = 'flex';
            btnBilling.classList.add('active');
            btnAnalytics.classList.remove('active');
        });
        btnAnalytics.addEventListener('click', function(e){
            e.preventDefault();
            chartsWrapper.style.display = 'grid';
            tableCard.style.display = 'none';
            dashboard.style.display = 'none';
            invoiceDetails.style.display = 'none';
            btnAnalytics.classList.add('active');
            btnBilling.classList.remove('active');
        });
    }

    document.addEventListener('DOMContentLoaded', initToggle);
</script>
<?php include '../views/handler.php'; ?>
</div></main></div></body></html>