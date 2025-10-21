// Fully dynamic analytics dashboard for admin_billing_analytics*.php

// API endpoint (update to match your working backend!)
const ANALYTICS_API = 'analytic_api.php';

const recordsPerPage = 5;
let currentPaymentsPage = 1;
let currentClientsPage = 1;
let analyticsData = null;

// Date pickers
flatpickr("#dateFrom", {
    dateFormat: "Y-m-d",
    defaultDate: new Date(new Date().getFullYear(), new Date().getMonth(), 1)
});
flatpickr("#dateTo", {
    dateFormat: "Y-m-d",
    defaultDate: new Date()
});

document.addEventListener('DOMContentLoaded', function() {
    fetchAndRenderAnalytics();

    document.getElementById('applyDateRange').addEventListener('click', function() {
        currentPaymentsPage = 1;
        currentClientsPage = 1;
        fetchAndRenderAnalytics();
    });

    document.getElementById('revenueChartType').addEventListener('change', function() {
        if (analyticsData) renderRevenueChart(this.value);
    });

    setupPaginationControls();
});

function setupPaginationControls() {
    document.getElementById('paymentsPrevBtn').addEventListener('click', function() {
        if (currentPaymentsPage > 1) {
            currentPaymentsPage--;
            renderRecentPaymentsTable();
        }
    });
    document.getElementById('paymentsNextBtn').addEventListener('click', function() {
        if (analyticsData && currentPaymentsPage < numPaymentsPages()) {
            currentPaymentsPage++;
            renderRecentPaymentsTable();
        }
    });
    document.getElementById('clientsPrevBtn').addEventListener('click', function() {
        if (currentClientsPage > 1) {
            currentClientsPage--;
            renderTopClientsTable();
        }
    });
    document.getElementById('clientsNextBtn').addEventListener('click', function() {
        if (analyticsData && currentClientsPage < numClientsPages()) {
            currentClientsPage++;
            renderTopClientsTable();
        }
    });
}

// Fetch analytics from backend API with date filters
function fetchAndRenderAnalytics() {
    const fromDate = document.getElementById('dateFrom').value;
    const toDate = document.getElementById('dateTo').value;
    let url = ANALYTICS_API;

    if (fromDate && toDate) {
        url += `?from=${encodeURIComponent(fromDate)}&to=${encodeURIComponent(toDate)}`;
    }

    fetch(url, { credentials: 'include' })
        .then(response => {
            if (!response.ok) {
                if (response.status === 403) {
                    alert('Unauthorized: You must be an admin.');
                    window.location.href = '../login.php';
                }
                throw new Error('Failed to fetch analytics');
            }
            return response.json();
        })
        .then(data => {
            analyticsData = data;
            currentPaymentsPage = 1;
            currentClientsPage = 1;
            updateAnalyticsCards();
            renderRevenueChart(document.getElementById('revenueChartType').value);
            renderPaymentStatusChart();
            renderTopClientsTable();
            renderRecentPaymentsTable();
        })
        .catch(error => {
            alert(error.message);
        });
}

// Update dashboard widgets/cards with analytics data
function updateAnalyticsCards() {
    // Fallback to 0 if not present
    document.getElementById('totalRevenue').textContent = `₱${(analyticsData.totalRevenue || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}`;
    document.getElementById('totalInvoices').textContent = analyticsData.totalInvoices || 0;
    document.getElementById('activeClients').textContent = analyticsData.activeClients || 0;
    document.getElementById('overdueInvoices').textContent = analyticsData.overdueInvoices || 0;

    // Growth rates: logic is up to you if you want to show comparison, but for now just blank
    document.getElementById('revenueGrowth').textContent = analyticsData.revenueGrowth ? `${analyticsData.revenueGrowth}%` : '';
    document.getElementById('invoicesGrowth').textContent = analyticsData.invoicesGrowth ? `${analyticsData.invoicesGrowth}%` : '';
    document.getElementById('clientsGrowth').textContent = analyticsData.clientsGrowth ? `${analyticsData.clientsGrowth}%` : '';
    document.getElementById('overdueGrowth').textContent = analyticsData.overdueGrowth ? `${analyticsData.overdueGrowth}%` : '';
}

// Render revenue trend chart (monthly/weekly/daily) using Chart.js
function renderRevenueChart(type) {
    const ctx = document.getElementById('revenueChart').getContext('2d');
    if (window.revenueChartInstance) window.revenueChartInstance.destroy();

    let dataArr = (analyticsData.revenueTrend && analyticsData.revenueTrend[type]) ? analyticsData.revenueTrend[type] : [];
    let labels = [];
    let values = [];

    if (type === 'monthly') {
        labels = dataArr.map(i => i.month || i.period || '');
        values = dataArr.map(i => i.revenue || 0);
    } else if (type === 'weekly') {
        labels = dataArr.map(i => i.week || i.period || '');
        values = dataArr.map(i => i.revenue || 0);
    } else if (type === 'daily') {
        labels = dataArr.map(i => i.day || i.period || '');
        values = dataArr.map(i => i.revenue || 0);
    }

    window.revenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Revenue',
                data: values,
                borderColor: '#4361ee',
                backgroundColor: 'rgba(67, 97, 238, 0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            return `₱${context.parsed.y.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₱' + value.toLocaleString('en-US', {minimumFractionDigits: 0});
                        }
                    }
                }
            }
        }
    });
}

// Render payment status distribution (doughnut chart) using Chart.js
function renderPaymentStatusChart() {
    const ctx = document.getElementById('paymentStatusChart').getContext('2d');
    if (window.paymentStatusChartInstance) window.paymentStatusChartInstance.destroy();

    const paymentStatus = analyticsData.paymentStatus || { paid: 0, pending: 0, overdue: 0 };
    window.paymentStatusChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Paid', 'Pending', 'Overdue'],
            datasets: [{
                data: [
                    paymentStatus.paid || 0,
                    paymentStatus.pending || 0,
                    paymentStatus.overdue || 0
                ],
                backgroundColor: [
                    '#28a745',
                    '#ffc107',
                    '#dc3545'
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            },
            cutout: '70%'
        }
    });
}

// Render paginated top clients table
function renderTopClientsTable() {
    const tableBody = document.getElementById('topClientsTable');
    const pageInfo = document.getElementById('clientsPageInfo');
    const prevBtn = document.getElementById('clientsPrevBtn');
    const nextBtn = document.getElementById('clientsNextBtn');

    tableBody.innerHTML = '';
    const clients = analyticsData.topClients || [];
    const startIndex = (currentClientsPage - 1) * recordsPerPage;
    const endIndex = startIndex + recordsPerPage;
    const pageData = clients.slice(startIndex, endIndex);

    pageData.forEach(client => {
        const row = document.createElement('tr');
        const names = (client.name || '').split(' ');
        const initials = names[0]?.charAt(0) + (names[1] ? names[1].charAt(0) : '');

        row.innerHTML = `
            <td>
                <div class="client-info">
                    <div class="client-avatar">${initials || '?'}</div>
                    ${client.name || ''}
                </div>
            </td>
            <td>${client.invoices || 0}</td>
            <td>₱${(client.totalPaid || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
            <td>${formatDate(client.lastPayment)}</td>
        `;
        tableBody.appendChild(row);
    });

    pageInfo.textContent = `Page ${currentClientsPage} of ${numClientsPages()}`;
    prevBtn.disabled = currentClientsPage === 1;
    nextBtn.disabled = currentClientsPage === numClientsPages();
}

function renderRecentPaymentsTable() {
    const tableBody = document.getElementById('recentPaymentsTable');
    const pageInfo = document.getElementById('paymentsPageInfo');
    const prevBtn = document.getElementById('paymentsPrevBtn');
    const nextBtn = document.getElementById('paymentsNextBtn');

    tableBody.innerHTML = '';
    const payments = analyticsData.recentPayments || [];
    const startIndex = (currentPaymentsPage - 1) * recordsPerPage;
    const endIndex = startIndex + recordsPerPage;
    const pageData = payments.slice(startIndex, endIndex);

    pageData.forEach(payment => {
        const row = document.createElement('tr');
        const names = (payment.client || '').split(' ');
        const initials = names[0]?.charAt(0) + (names[1] ? names[1].charAt(0) : '');

        let statusClass = '';
        if (payment.status === 'paid') statusClass = 'status-paid';
        else if (payment.status === 'pending') statusClass = 'status-pending';
        else if (payment.status === 'overdue') statusClass = 'status-overdue';

        row.innerHTML = `
            <td>${payment.invoice || ''}</td>
            <td>
                <div class="client-info">
                    <div class="client-avatar">${initials || '?'}</div>
                    ${payment.client || ''}
                </div>
            </td>
            <td>₱${(payment.amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
            <td>${formatDate(payment.date)}</td>
            <td><span class="status-badge ${statusClass}">${payment.status ? (payment.status.charAt(0).toUpperCase() + payment.status.slice(1)) : ''}</span></td>
        `;
        tableBody.appendChild(row);
    });

    pageInfo.textContent = `Page ${currentPaymentsPage} of ${numPaymentsPages()}`;
    prevBtn.disabled = currentPaymentsPage === 1;
    nextBtn.disabled = currentPaymentsPage === numPaymentsPages();
}

function numPaymentsPages() {
    return Math.max(1, Math.ceil((analyticsData.recentPayments?.length || 0) / recordsPerPage));
}

function numClientsPages() {
    return Math.max(1, Math.ceil((analyticsData.topClients?.length || 0) / recordsPerPage));
}

function formatDate(dateString) {
    if (!dateString) return '';
    const options = { year: 'numeric', month: 'short', day: 'numeric' };
    const d = new Date(dateString);
    return isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-US', options);
}