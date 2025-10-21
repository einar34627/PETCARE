<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}
$user_id = $_SESSION['user_id'];
include 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Billing - PetCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../assets/billing.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container" style="max-width: 1600px;">
        <div class="main-content" style="margin-top:2.5rem; display: grid; grid-template-columns: 1.5fr 1.2fr; gap: 36px; min-height: 700px;">
            <!-- Invoices List Card -->
            <div class="table-card" style="min-height: 650px;">
                <div class="card-header" style="margin-bottom:2px; justify-content:space-between;">
                    <span class="card-title" style="font-size:1.4rem;"><i class="fas fa-list"></i> My Invoices</span>
                    <div class="search-bar">
                        <input type="text" id="invoiceSearchInput" placeholder="Search..." autocomplete="off" style="font-size:1.1rem; min-width:200px;" />
                        <button id="searchBtn" type="button" style="background:none;border:none;padding:0;cursor:pointer;">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                <div class="table-container">
                    <div class="table-scroll" style="max-height: 520px;">
                        <table style="font-size:1.08rem;">
                            <thead>
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Qty</th>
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
            <!-- Invoice Details Card -->
            <div class="invoice-details" id="invoiceDetails" style="min-height: 650px;">
                <div class="no-invoice">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <h3 style="font-size:1.5rem;">Select an invoice to view details</h3>
                    <p style="font-size:1.1rem;">Click on any invoice from the list to see the full details and process payment</p>
                </div>
            </div>
        </div>
    </div>
    <!-- Service Rendered Modal -->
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
                            <th>Medicine/Service</th>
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
    <!-- Toast only -->
    <div class="toast" id="toast" style="display:none;">
        <span class="toast-icon"><i class="fas fa-circle-check"></i></span>
        <span class="toast-msg" id="toastMsg"></span>
    </div>

    <script>
    document.addEventListener("DOMContentLoaded", function() {
        fetchInvoices();
        document.getElementById('searchBtn').addEventListener('click', fetchInvoices);
        document.getElementById('invoiceSearchInput').addEventListener('input', function(e) {
            fetchInvoices();
        });
        document.getElementById('serviceModalClose').onclick = function() {
            document.getElementById('serviceModalBg').classList.remove('active');
        };
    });

    let selectedRow = null;
    let PAGE_SIZE = 10;
    let invoiceData = [];
    let pagedInvoices = [];
    let currentPage = 1;
    let payModal = null;
    let currentPayBillingID = null;

    function paginateInvoices(data, pageSize) {
        let pages = [];
        for (let i = 0; i < data.length; i += pageSize) {
            pages.push(data.slice(i, i + pageSize));
        }
        return pages;
    }

    function renderPaginationControls(totalPages) {
        const container = document.getElementById('paginationContainer');
        container.innerHTML = "";
        if (totalPages <= 1) return;
        let prevBtn = document.createElement('button');
        prevBtn.className = "pagination-btn";
        prevBtn.innerHTML = "&laquo;";
        prevBtn.disabled = currentPage === 1;
        prevBtn.onclick = () => gotoPage(currentPage - 1);
        container.appendChild(prevBtn);
        for (let i = 1; i <= totalPages; i++) {
            let btn = document.createElement('button');
            btn.className = "pagination-btn" + (i === currentPage ? " active" : "");
            btn.textContent = i;
            btn.onclick = () => gotoPage(i);
            container.appendChild(btn);
        }
        let nextBtn = document.createElement('button');
        nextBtn.className = "pagination-btn";
        nextBtn.innerHTML = "&raquo;";
        nextBtn.disabled = currentPage === totalPages;
        nextBtn.onclick = () => gotoPage(currentPage + 1);
        container.appendChild(nextBtn);
    }

    function gotoPage(page) {
        if (page < 1 || page > pagedInvoices.length) return;
        currentPage = page;
        renderInvoices(invoiceData, true);
    }

    function fetchInvoices() {
        const search = document.getElementById('invoiceSearchInput').value;
        fetch('user_transaction_api.php?search=' + encodeURIComponent(search))
            .then(res => res.json())
            .then(data => {
                // Sort: Pending first, then by date descending
                data.sort(function(a, b) {
                    if ((a.status || '').toLowerCase() === 'pending' && (b.status || '').toLowerCase() !== 'pending') return -1;
                    if ((b.status || '').toLowerCase() === 'pending' && (a.status || '').toLowerCase() !== 'pending') return 1;
                    let dateA = new Date(a.datetransac || a.created_at || 0);
                    let dateB = new Date(b.datetransac || b.created_at || 0);
                    return dateB - dateA;
                });
                invoiceData = data;
                renderInvoices(invoiceData);
                if (invoiceData.length > 0) {
                    selectInvoiceRow(0);
                } else {
                    document.getElementById('invoiceDetails').innerHTML = `<div class='no-invoice'><i class='fas fa-file-invoice-dollar'></i><h3 style='font-size:1.5rem;'>Select an invoice to view details</h3><p style='font-size:1.1rem;'>Click on any invoice from the list to see the full details and process payment</p></div>`;
                }
            });
    }

    function renderInvoices(data, paginated = false) {
        pagedInvoices = paginateInvoices(data, PAGE_SIZE);
        let page = currentPage;
        if (!paginated) page = 1;
        currentPage = page;
        const tbody = document.getElementById('invoiceTableBody');
        tbody.innerHTML = '';
        let rows = pagedInvoices[page - 1] || [];
        if (data.length === 0 || rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" style="text-align:center;color:#b0b6c1; font-size:1.15rem;">No invoices found.</td></tr>`;
            renderPaginationControls(1);
            return;
        }
        rows.forEach((row, idx) => {
            let statusClass = row.status === "Paid" ? "status-paid" : (row.status === "Overdue" ? "status-overdue" : "status-pending");
            tbody.innerHTML += `
                <tr style="cursor:pointer; font-size:1.13rem;${selectedRow===((page-1)*PAGE_SIZE+idx)?'background:#e3f2fd;':''}" onclick="selectInvoiceRow(${((page-1)*PAGE_SIZE)+idx})" data-billing-id="${row.billing_id}">
                    <td>${row.t_number || row.transactionID}</td>
                    <td>${row.quantity || '-'}</td>
                    <td>₱${parseFloat(row.price).toFixed(2)}</td>
                    <td><span class="status-badge ${statusClass}">${row.status}</span></td>
                    <td>${row.datetransac || '-'}</td>
                </tr>
            `;
        });
        renderPaginationControls(pagedInvoices.length);
    }

    function selectInvoiceRow(idx) {
        selectedRow = idx;
        renderInvoices(invoiceData, true);
        const row = invoiceData[idx];
        renderInvoiceDetails(row);
    }

    function renderInvoiceDetails(data) {
        if (!data) {
            document.getElementById('invoiceDetails').innerHTML = `<div class='no-invoice'><i class='fas fa-file-invoice-dollar'></i><h3>Select an invoice to view details</h3><p>Click on any invoice from the list to see the full details and process payment</p></div>`;
            return;
        }
        let statusClass = data.status === "Paid" ? "status-paid" : (data.status === "Overdue" ? "status-overdue" : "status-pending");
        let tax = (parseFloat(data.price) * 0.12);
        let total = parseFloat(data.price) + tax;
        let amountPaid = data.amount_paid ? parseFloat(data.amount_paid) : 0;
        let balanceDue = total - amountPaid;

        // Payment status section
        let paymentStatusSection = "";
        let printBtn = `
            <button class="btn btn-outline" id="printInvoiceBtn" style="margin-right:8px;">
                <i class="fas fa-print"></i> Print
            </button>
        `;

        // Only show pay button if not paid and not for confirmation
        let payBtn = "";
        if (data.status !== "Paid" && data.status !== "For Confirmation") {
            payBtn = `
                <button class="btn btn-primary" style="background:#4a90e2;color:#fff;" onclick="showPayModal(${data.billing_id}, ${balanceDue.toFixed(2)})">
                    <i class="fas fa-credit-card"></i> Pay Now
                </button>
            `;
        }

        if (data.status === "Pending" || data.status === "For Confirmation") {
            paymentStatusSection = `
                <div class="payment-validation payment-waiting" style="margin-top:20px;background:#fffde7;border-radius:7px;padding:14px 18px;">
                    <div class="validation-title" style="color:#e57f00;font-weight:700;">
                        <i class="fas fa-hourglass-half"></i> Waiting for admin approval/payment.
                    </div>
                    <div class="validation-message" style="color:#e57f00;">
                        Your payment has been submitted. Please wait for admin validation.
                    </div>
                </div>
            `;
        } else if (data.status === "Paid") {
            paymentStatusSection = `
                <div class="payment-validation payment-complete" style="margin-top:20px;background:#e8f5e9;border-radius:7px;padding:14px 18px;">
                    <div class="validation-title" style="color:#43b85c;font-weight:700;">
                        <i class="fas fa-check-circle"></i> Payment Complete
                    </div>
                    <div class="validation-message" style="color:#43b85c;">
                        This invoice has been fully paid. No balance due.
                    </div>
                </div>
            `;
        } else if (data.status === "Partial") {
            paymentStatusSection = `
                <div class="payment-validation payment-partial" style="margin-top:20px;background:#e3f2fd;border-radius:7px;padding:14px 18px;">
                    <div class="validation-title" style="color:#3d7bd6;font-weight:700;">
                        <i class="fas fa-info-circle"></i> Partial Payment Received
                    </div>
                    <div class="validation-message" style="color:#2064c5;">
                        This invoice has a remaining balance of <span class="balance-due" style="color:#e53935;">₱${balanceDue.toFixed(2)}</span>.
                    </div>
                </div>
            `;
        } else if (data.status === "Overdue") {
            paymentStatusSection = `
                <div class="payment-validation payment-required" style="margin-top:20px;background:#ffebee;border-radius:7px;padding:14px 18px;">
                    <div class="validation-title" style="color:#e53935;font-weight:700;">
                        <i class="fas fa-exclamation-circle"></i> Payment Required
                    </div>
                    <div class="validation-message" style="color:#e53935;">
                        No payment has been received for this invoice. Full amount of <span class="balance-due" style="color:#e53935;">₱${total.toFixed(2)}</span> is due.
                    </div>
                </div>
            `;
        }

        let buttonsHtml = printBtn + payBtn;

        let html = `
            <div class="invoice-header">
                <div>
                    <span class="section-title" style="font-size:1.4rem;"><i class="fas fa-file-invoice"></i> INVOICE DETAILS</span>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:1.1rem;font-weight:700;">${data.t_number || data.transactionID} <span class="status-badge ${statusClass}">${data.status}</span></div>
                    <div style="font-size:0.95rem;">Date: ${data.datetransac ? new Date(data.datetransac).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '-'}</div>
                    <div style="font-size:0.95rem;">Due Date: ${data.datetransac ? new Date(new Date(data.datetransac).getTime() + 5*24*60*60*1000).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '-'}</div>
                </div>
            </div>
            <div style="margin-bottom:1.2rem;"><strong>Bill To:</strong> <span style="font-weight:600;">You</span></div>
            <div class="payment-summary" style="background:#e3f2fd;">
                <div class="summary-row"><span>Subtotal:</span><span>₱${parseFloat(data.price).toFixed(2)}</span></div>
                <div class="summary-row"><span>Tax (12%):</span><span>₱${tax.toFixed(2)}</span></div>
                <div class="summary-row total-row"><span>Total:</span><span>₱${total.toFixed(2)}</span></div>
                <div class="summary-row"><span>Amount Paid:</span><span>₱${amountPaid.toFixed(2)}</span></div>
                <div class="summary-row"><span style="color:#e53935;font-weight:600;">Balance Due:</span><span style="color:#e53935;font-weight:600;">₱${balanceDue.toFixed(2)}</span></div>
            </div>
            ${paymentStatusSection}
            <div style="margin:1rem 0 0.5rem 0;">
                <a href="javascript:void(0);" class="modal-link" onclick="showServiceModal('${data.transactionID}', '${data.t_number || ''}')"><i class="fas fa-paw"></i> Services Rendered</a>
            </div>
            <div class="payment-actions" style="margin-top:18px;display:flex;gap:10px;align-items:center;">
                ${buttonsHtml}
            </div>
        `;
        document.getElementById('invoiceDetails').innerHTML = html;

        // Attach print handler for the new button
        let printBtnElem = document.getElementById('printInvoiceBtn');
        if (printBtnElem) printBtnElem.onclick = function() { window.print(); };
    }

    // Modal for Pay Now - DYNAMICALLY CREATED AND HANDLER ATTACHED!
    function showPayModal(billing_id, amount) {
        if (payModal) payModal.remove();
        payModal = document.createElement('div');
        payModal.className = 'modal-bg active';
        currentPayBillingID = billing_id;
        payModal.innerHTML = `
            <div class="modal payment-modal">
                <span class="modal-close" onclick="payModal.remove()">&times;</span>
                <div class="modal-header" style="font-size: 1.5rem;">
                    <i class="fas fa-credit-card"></i>
                    <span style="font-weight:600;">Pay Invoice</span>
                </div>
                <form id="paymentModalForm">
                    <label for="paymentAmount" style="font-weight:600;">Payment Amount</label>
                    <input type="number" id="paymentAmount" name="paymentAmount" min="0" step="0.01" value="${amount}" required style="font-size:18px;padding:7px 10px;width:100%;max-width:270px;margin-left:2rem;">
                    <button type="submit" class="btn btn-primary" style="width:100%;max-width:270px;align-self:center;display:flex;align-items:center;justify-content:center;margin-top:1rem;">
                        <span style="margin-right:6px;display:inline-flex;align-items:center;justify-content:center;">
                            <i class="fas fa-circle-check"></i>
                        </span>
                        Pay Now
                    </button>
                </form>
            </div>
        `;
        document.body.appendChild(payModal);

        document.getElementById('paymentModalForm').onsubmit = function(e) {
            e.preventDefault();
            const amt = document.getElementById('paymentAmount').value;
            fetch('user_payment.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    billing_id: currentPayBillingID,
                    payment_amount: amt
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast('Payment successful!');
                    payModal.remove();
                    fetchInvoices();
                } else {
                    showToast('Payment failed: ' + (data.message || 'Unknown error'));
                }
            })
            .catch((err) => {
                showToast('Payment failed: Network or server error');
            });
        };
    }

    function showServiceModal(transactionID, tNumber) {
        fetch('user_transaction_api.php?transactionID=' + encodeURIComponent(transactionID))
            .then(res => res.json())
            .then(data => {
                const modalBg = document.getElementById('serviceModalBg');
                const tbody = document.getElementById('serviceModalTable').querySelector('tbody');
                tbody.innerHTML = "";
                if (!data || !data.length) {
                    tbody.innerHTML = `<tr><td colspan="3" style="text-align:center;color:#b0b6c1;">No services found.</td></tr>`;
                } else {
                    data = data.filter(item => item.transactionID == transactionID || item.t_number == tNumber);
                    if (data.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="3" style="text-align:center;color:#b0b6c1;">No services found.</td></tr>`;
                    } else {
                        data.forEach(item => {
                            tbody.innerHTML += `
                                <tr>
                                    <td>${item.medicine_name || '-'}</td>
                                    <td>${item.quantity || '-'}</td>
                                    <td>₱${item.price ? parseFloat(item.price).toFixed(2) : '-'}</td>
                                </tr>
                            `;
                        });
                    }
                }
                modalBg.classList.add('active');
            });
    }

    function showToast(msg) {
        const toast = document.getElementById('toast');
        document.getElementById('toastMsg').innerText = msg;
        toast.style.display = 'flex';
        setTimeout(() => { toast.style.display = 'none'; }, 2500);
    }
    </script>
    <?php include '../views/handler.php'; ?>
</body>
</html>