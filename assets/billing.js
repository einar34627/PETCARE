// --- PAGINATION SETTINGS ---
const PAGE_SIZE = 10;
const PAGINATION_VISIBLE = 3;

let invoiceList = [];
let filteredInvoiceList = [];
let pagedInvoices = [];
let sortedInvoiceList = [];
let currentPage = 1;
let selectedInvoiceIndex = null;
let selectedInvoice = null;
let statsCache = null;

function formatPeso(amount) {
    return '₱' + parseFloat(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function computeDueDate(dateStr) {
    let date = new Date(dateStr);
    if (isNaN(date.getTime())) return '';
    date.setDate(date.getDate() + 5);
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function computeTax(amount) {
    return parseFloat(amount) * 0.12;
}

function updateStatsCards(data, prevData = []) {
    const now = new Date();
    const thisMonth = now.getMonth();
    const thisYear = now.getFullYear();
    const lastMonth = (thisMonth === 0) ? 11 : thisMonth - 1;
    const lastMonthYear = (thisMonth === 0) ? (thisYear - 1) : thisYear;

    let stats = { totalInvoices: 0, totalRevenue: 0, totalOutstanding: 0, overdueCount: 0, thisMonthRevenue: 0 };
    let prevStats = { totalInvoices: 0, totalRevenue: 0, thisMonthRevenue: 0 };

    function getPaidDate(inv) {
        if (inv.paid_date) return new Date(inv.paid_date);
        if (inv.status && inv.status.toLowerCase() === 'paid') return new Date(inv.datetransac);
        return null;
    }

    stats.totalInvoices = data.length;
    data.forEach(inv => {
        const amount = parseFloat(inv.price || 0);
        const paid = parseFloat(inv.amount_paid || 0);
        const status = (inv.status || '').toLowerCase();
        stats.totalRevenue += paid;
        if (status === 'pending' || status === 'partial' || paid < amount) {
            stats.totalOutstanding += (amount - paid);
        }
        if (status === 'overdue') {
            stats.overdueCount++;
        }
        let paidDate = getPaidDate(inv);
        if (paidDate && !isNaN(paidDate.getTime()) && paidDate.getMonth() === thisMonth && paidDate.getFullYear() === thisYear) {
            stats.thisMonthRevenue += paid;
        }
    });

    prevStats.totalInvoices = prevData.length;
    prevData.forEach(inv => {
        const amount = parseFloat(inv.price || 0);
        const paid = parseFloat(inv.amount_paid || 0);
        prevStats.totalRevenue += paid;
        let paidDate = getPaidDate(inv);
        if (paidDate && !isNaN(paidDate.getTime()) && paidDate.getMonth() === lastMonth && paidDate.getFullYear() === lastMonthYear) {
            prevStats.thisMonthRevenue += paid;
        }
    });

    document.getElementById('totalInvoices').textContent = stats.totalInvoices;
    document.getElementById('totalRevenue').textContent = formatPeso(stats.totalRevenue);
    document.getElementById('totalOutstanding').textContent = formatPeso(stats.totalOutstanding);
    document.getElementById('overdueCount').textContent = stats.overdueCount;
    document.getElementById('monthRevenue').textContent = formatPeso(stats.thisMonthRevenue);

    function pctGrowth(now, prev) {
        if (prev === 0) return now > 0 ? 100 : 0;
        return Math.round(((now - prev) / prev) * 100);
    }
    document.getElementById('invoicesGrowth').textContent = pctGrowth(stats.totalInvoices, prevStats.totalInvoices) + "%";
    document.getElementById('revenueGrowth').textContent = pctGrowth(stats.totalRevenue, prevStats.totalRevenue) + "%";
    document.getElementById('monthGrowth').textContent = pctGrowth(stats.thisMonthRevenue, prevStats.thisMonthRevenue) + "%";
}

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

    let startPage = Math.max(1, currentPage - Math.floor(PAGINATION_VISIBLE / 2));
    let endPage = startPage + PAGINATION_VISIBLE - 1;
    if (endPage > totalPages) {
        endPage = totalPages;
        startPage = Math.max(1, endPage - PAGINATION_VISIBLE + 1);
    }

    let prevBtn = document.createElement('button');
    prevBtn.className = "pagination-btn";
    prevBtn.innerHTML = "&laquo;";
    prevBtn.disabled = currentPage === 1;
    prevBtn.onclick = () => gotoPage(currentPage - 1);
    container.appendChild(prevBtn);

    for (let i = startPage; i <= endPage; i++) {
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
    renderInvoices(filteredInvoiceList, true);
}

function renderInvoices(data, paginated = false, keepStats = false) {
    sortedInvoiceList = [...data];
    sortedInvoiceList.sort((a, b) => {
        if ((a.status || '').toLowerCase() === 'pending' && (b.status || '').toLowerCase() !== 'pending') return -1;
        if ((b.status || '').toLowerCase() === 'pending' && (a.status || '').toLowerCase() !== 'pending') return 1;
        let dateA = new Date(a.datetransac || a.created_at || 0);
        let dateB = new Date(b.datetransac || b.created_at || 0);
        return dateB - dateA;
    });

    pagedInvoices = paginateInvoices(sortedInvoiceList, PAGE_SIZE);
    let page = currentPage;
    if (!paginated) page = 1;
    currentPage = page;
    const tbody = document.getElementById('invoiceTableBody');
    tbody.innerHTML = '';
    let rows = pagedInvoices[page - 1] || [];
    if (sortedInvoiceList.length === 0 || rows.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" style="text-align:center; color:var(--danger); font-weight:600;">
                    <i class="fas fa-exclamation-circle"></i> No transaction data available.
                </td>
            </tr>
        `;
        renderPaginationControls(1);
        if (!keepStats) updateStatsCards(invoiceList, statsCache || []);
        return;
    }
    rows.forEach((inv, idx) => {
        let realIdx = (page-1)*PAGE_SIZE+idx;
        let status = inv.status || "Pending";
        let badgeClass = "status-pending";
        if (status.toLowerCase() === "paid") badgeClass = "status-paid";
        else if (status.toLowerCase() === "overdue") badgeClass = "status-overdue";
        else if (status.toLowerCase() === "partial") badgeClass = "status-partial";
        let date = inv.datetransac || '';
        tbody.innerHTML += `
            <tr class="invoice-row${selectedInvoiceIndex === realIdx ? ' selected' : ''}" data-idx="${realIdx}">
                <td class="invoice-cell">${inv.t_number || ''}</td>
                <td class="invoice-cell">${inv.pet_owner || ''}</td>
                <td class="invoice-cell">${formatPeso(inv.price || 0)}</td>
                <td class="invoice-cell"><span class="status-badge ${badgeClass}">${status.charAt(0).toUpperCase() + status.slice(1)}</span></td>
                <td class="invoice-cell">${date ? new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : ''}</td>
            </tr>
        `;
    });
    renderPaginationControls(pagedInvoices.length);
    if (!keepStats) updateStatsCards(invoiceList, statsCache || []);
    attachInvoiceRowListeners();
}

function attachInvoiceRowListeners() {
    document.querySelectorAll('.invoice-row').forEach(row => {
        row.style.cursor = "pointer";
        row.querySelectorAll('.invoice-cell').forEach(cell => {
            cell.style.cursor = "pointer";
            cell.onclick = function(e) {
                document.querySelectorAll('.invoice-row').forEach(r => r.classList.remove('selected'));
                row.classList.add('selected');
                let idx = parseInt(row.getAttribute('data-idx'));
                selectedInvoiceIndex = idx;
                renderInvoiceDetails(sortedInvoiceList[idx]);
            };
        });
        row.onclick = function(e) {
            document.querySelectorAll('.invoice-row').forEach(r => r.classList.remove('selected'));
            row.classList.add('selected');
            let idx = parseInt(row.getAttribute('data-idx'));
            selectedInvoiceIndex = idx;
            renderInvoiceDetails(sortedInvoiceList[idx]);
        };
    });
}

function renderInvoiceDetails(invoice) {
    selectedInvoice = invoice;
    if (!invoice) {
        document.getElementById('invoiceDetails').innerHTML = `
            <div class="no-invoice">
                <i class="fas fa-file-invoice-dollar"></i>
                <h3>Select an invoice to view details</h3>
                <p>Click on any invoice from the list to see the full details and validate payment</p>
            </div>
        `;
        return;
    }
    let status = invoice.status || "Pending";
    let badgeClass = "status-pending";
    if (status.toLowerCase() === "paid") badgeClass = "status-paid";
    else if (status.toLowerCase() === "overdue") badgeClass = "status-overdue";
    else if (status.toLowerCase() === "partial") badgeClass = "status-partial";
    let date = invoice.datetransac || '';
    let paidDate = invoice.paid_date || "";
    let dueDate = computeDueDate(date);

    let subtotal = parseFloat(invoice.price || 0);
    let tax = computeTax(subtotal);
    let total = subtotal + tax;
    let paid = parseFloat(invoice.amount_paid || 0);
    let balance = total - paid;

    let showPaidDate = status.toLowerCase() === "paid";
    let paidDateStr = paidDate ? new Date(paidDate).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : "";

    let recordPaymentBtn = "";
    if (status.toLowerCase() !== "paid") {
        recordPaymentBtn = `
            <button class="btn btn-primary" id="openPaymentModalBtn">
                <i class="fas fa-credit-card"></i> Record Payment
            </button>
        `;
    }

    let paymentStatusSection = "";
    let paymentDetailsMsg = "";
    let paymentValidationMsg = "";
    let paymentValidationClass = "";
    let balanceLabel = "Balance Due:";

    // --- Admin: Pending invoice means waiting for user to pay ---
    if (status.toLowerCase() === "pending") {
        paymentValidationClass = "payment-waiting";
        paymentStatusSection = `
            <div class="payment-validation payment-waiting" style="margin-top:20px;background:#fffde7;border-radius:7px;padding:14px 18px;">
                <div class="validation-title" style="color:#e57f00;font-weight:700;">
                    <i class="fas fa-hourglass-half"></i> Waiting for user to pay
                </div>
                <div class="validation-message" style="color:#e57f00;">
                    This invoice is pending. Waiting for the user to submit payment. Once payment is made, status will update to "For Confirmation" and admin can approve.
                </div>
            </div>
        `;
        balanceLabel = "<span style='color:#e57f00;'>Balance Due:</span>";
    } else if (status.toLowerCase() === "for confirmation") {
        paymentValidationClass = "payment-waiting";
        paymentStatusSection = `
            <div class="payment-validation payment-waiting" style="margin-top:20px;background:#fffde7;border-radius:7px;padding:14px 18px;">
                <div class="validation-title" style="color:#e57f00;font-weight:700;">
                    <i class="fas fa-hourglass-half"></i> Waiting for admin approval/payment
                </div>
                <div class="validation-message" style="color:#e57f00;">
                    Payment has been submitted by the user. Please review and approve.
                </div>
            </div>
        `;
        balanceLabel = "<span style='color:#e57f00;'>Balance Due:</span>";
    } else if (balance === 0) {
        paymentValidationClass = "payment-complete";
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
    } else if (paid > 0) {
        paymentValidationClass = "payment-partial";
        paymentStatusSection = `
            <div class="payment-validation payment-partial" style="margin-top:20px;background:#e3f2fd;border-radius:7px;padding:14px 18px;">
                <div class="validation-title" style="color:#3d7bd6;font-weight:700;">
                    <i class="fas fa-info-circle"></i> Partial Payment Received
                </div>
                <div class="validation-message" style="color:#2064c5;">
                    This invoice has a remaining balance of <span class="balance-due" style="color:#e53935;">${formatPeso(balance)}</span>.
                </div>
            </div>
        `;
    } else {
        paymentValidationClass = "payment-required";
        paymentStatusSection = `
            <div class="payment-validation payment-required" style="margin-top:20px;background:#ffebee;border-radius:7px;padding:14px 18px;">
                <div class="validation-title" style="color:#e53935;font-weight:700;">
                    <i class="fas fa-exclamation-circle"></i> Payment Required
                </div>
                <div class="validation-message" style="color:#e53935;">
                    No payment has been received for this invoice. Full amount of <span class="balance-due" style="color:#e53935;">${formatPeso(total)}</span> is due.
                </div>
            </div>
        `;
    }

    let printBtn = `
        <button class="btn btn-outline" id="printInvoiceBtn" style="margin-right:8px;">
            <i class="fas fa-print"></i> Print
        </button>
    `;
    let reminderBtn = `
        <button class="btn btn-outline" id="reminderBtn" style="margin-right:8px;">
            <i class="fas fa-info-circle"></i> Reminder
        </button>
    `;

    let amountPaidHTML = `<span style="color:#e53935;font-weight:600;">${formatPeso(paid)}</span>`;

    document.getElementById('invoiceDetails').innerHTML = `
        <div class="invoice-header">
            <div>
                <h3 style="font-size:2rem;font-weight:600;letter-spacing:1px;">INVOICE DETAILS</h3>
                <p style="font-size:1.1rem;"><strong>${invoice.t_number || ''}</strong> - <span class="status-badge ${badgeClass}">${status.charAt(0).toUpperCase() + status.slice(1)}</span></p>
            </div>
            <div style="text-align: right;">
                <p><strong>Date:</strong> ${date ? new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : ''}</p>
                ${showPaidDate ? `<p><strong>Paid Date:</strong> ${paidDateStr || '-'}</p>` : `<p><strong>Due Date:</strong> ${dueDate}</p>`}
            </div>
        </div>
        <div class="invoice-content">
            <div class="invoice-info">
                <div class="invoice-info-sep">
                    <div class="section-title">Bill To:</div>
                    <p style="font-weight:700;font-size:1.1rem;">${invoice.pet_owner || ''}</p>
                </div>
            </div>
            <div class="payment-summary" style="background:#eaf3fe;padding:1rem;border-radius:8px;">
                <div class="summary-row">
                    <span>Subtotal:</span>
                    <span>${formatPeso(subtotal)}</span>
                </div>
                <div class="summary-row">
                    <span>Tax (12%):</span>
                    <span>${formatPeso(tax)}</span>
                </div>
                <div class="summary-row total-row" style="font-weight:700;">
                    <span>Total:</span>
                    <span>${formatPeso(total)}</span>
                </div>
                <div class="summary-row">
                    <span>Amount Paid:</span>
                    ${amountPaidHTML}
                </div>
                <div class="summary-row total-row">
                    ${balanceLabel}
                    <span class="balance-due" style="color:#e53935;">${formatPeso(balance)}</span>
                </div>
            </div>
            ${paymentStatusSection}
            <div style="margin-top:18px;">
                <span class="modal-link" id="serviceRenderedLink"><i class="fas fa-paw"></i> Services Rendered</span>
            </div>
        </div>
        <div class="payment-actions" style="margin-top:18px;display:flex;gap:10px;align-items:center;">
            ${printBtn}
            ${reminderBtn}
            ${recordPaymentBtn}
        </div>
    `;
    document.getElementById('serviceRenderedLink').addEventListener('click', openServiceModal);
    let payBtn = document.getElementById('openPaymentModalBtn');
    if (payBtn) payBtn.onclick = openPaymentModal;

    let printBtnElem = document.getElementById('printInvoiceBtn');
    if (printBtnElem) {
        printBtnElem.onclick = function() {
            window.print();
        };
    }
    // Reminder button can be attached if you want a handler
}

function showToast(msg, type = 'success') {
    const toast = document.getElementById('toast');
    document.getElementById('toastMsg').textContent = msg;
    toast.classList.remove('toast-success', 'toast-error');
    if (type === 'success') {
        toast.querySelector('.toast-icon').innerHTML = '<i class="fas fa-circle-check"></i>';
        toast.classList.add('toast-success');
    } else {
        toast.querySelector('.toast-icon').innerHTML = '<i class="fas fa-exclamation-circle"></i>';
        toast.classList.add('toast-error');
    }
    toast.classList.add('show');
    toast.style.display = 'flex';
    setTimeout(() => {
        toast.classList.remove('show');
        toast.style.display = 'none';
    }, 2300);
}

function openPaymentModal() {
    if (!selectedInvoice) {
        showToast('No invoice selected.', 'error');
        return;
    }
    let paid = parseFloat(selectedInvoice.amount_paid || 0);

    const modalBg = document.getElementById('paymentModalBg');
    modalBg.classList.add('active');
    const paymentAmountInput = document.getElementById('paymentAmount');
    if (!selectedInvoice.amount_paid || paid === 0) {
        paymentAmountInput.value = "No amount paid by user";
        paymentAmountInput.style.color = "#e53935";
        paymentAmountInput.style.fontWeight = "700";
    } else {
        paymentAmountInput.value = paid.toFixed(2);
        paymentAmountInput.style.color = "#212121";
        paymentAmountInput.style.fontWeight = "600";
    }
    paymentAmountInput.readOnly = true;
    paymentAmountInput.style.fontSize = "1.2rem";
    paymentAmountInput.style.background = "#f6fafd";
    paymentAmountInput.style.textAlign = "center";
    paymentAmountInput.style.padding = "10px 14px";
    paymentAmountInput.style.borderRadius = "8px";
    paymentAmountInput.style.border = "1px solid #d0d7e3";
    paymentAmountInput.style.width = "100%";
    paymentAmountInput.style.boxSizing = "border-box";
    paymentAmountInput.style.marginBottom = "10px";

    let reminderDiv = document.getElementById('paymentModalReminder');
    if (!reminderDiv) {
        reminderDiv = document.createElement('div');
        reminderDiv.id = 'paymentModalReminder';
        reminderDiv.style.background = "#eaf3fe";
        reminderDiv.style.color = "#2064c5";
        reminderDiv.style.borderRadius = "7px";
        reminderDiv.style.padding = "8px 11px";
        reminderDiv.style.marginBottom = "11px";
        reminderDiv.style.fontSize = "1rem";
        reminderDiv.style.textAlign = "center";
        reminderDiv.style.border = "1px solid #b1d4fd";
        reminderDiv.innerHTML = `<i class="fas fa-info-circle" style="margin-right:6px;"></i>
        Reminder: Only the admin can update the invoice status. Amount Paid is set by user payment.`;
        paymentAmountInput.parentNode.insertBefore(reminderDiv, paymentAmountInput.nextSibling);
    } else {
        reminderDiv.style.display = "block";
    }

    let errorDiv = document.getElementById('paymentModalError');
    if (errorDiv) errorDiv.remove();
}

function closePaymentModal() {
    document.getElementById('paymentModalBg').classList.remove('active');
    let errorDiv = document.getElementById('paymentModalError');
    if (errorDiv) errorDiv.remove();
    let reminderDiv = document.getElementById('paymentModalReminder');
    if (reminderDiv) reminderDiv.style.display = "none";
}
document.getElementById('paymentModalClose').onclick = closePaymentModal;
document.getElementById('paymentModalBg').onclick = function(e) {
    if (e.target === this) closePaymentModal();
};

document.getElementById('paymentModalForm').onsubmit = function(e) {
    e.preventDefault();
    if (!selectedInvoice) {
        showToast('No invoice selected.', 'error');
        return;
    }
    let paid = parseFloat(selectedInvoice.amount_paid || 0);

    let errorDiv = document.getElementById('paymentModalError');
    if (errorDiv) errorDiv.remove();

    // Show error if payment amount is "No amount paid by user" (0 or blank)
    if (!selectedInvoice.amount_paid || paid === 0) {
        showModalError("No amount paid by user.");
        return;
    }

    fetch('bill_payment.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            transactionID: selectedInvoice.transactionID,
            payment_amount: paid
        })
    })
    .then(res => res.json())
    .then(resp => {
        if (resp.success) {
            showToast(`Payment of ${formatPeso(paid)} recorded successfully for ${selectedInvoice.t_number}.`, 'success');
            fetch('transaction_api.php?all=1')
                .then(response => response.json())
                .then(data => {
                    invoiceList = data.current || [];
                    statsCache = data.previous || [];
                    filteredInvoiceList = invoiceList.slice();
                    currentPage = 1;
                    renderInvoices(filteredInvoiceList, false);
                    renderInvoiceDetails(null);
                });
            closePaymentModal();
        } else {
            showModalError(resp.message || 'Payment failed. Try again.');
        }
    }).catch(() => {
        showModalError('Payment failed. Try again.');
    });
};

function showModalError(msg) {
    let errorDiv = document.createElement('div');
    errorDiv.id = 'paymentModalError';
    errorDiv.style.background = "#fff7e6";
    errorDiv.style.color = "#e66b00";
    errorDiv.style.border = "1px solid #ffcfa5";
    errorDiv.style.borderRadius = "7px";
    errorDiv.style.padding = "8px 12px";
    errorDiv.style.marginBottom = "12px";
    errorDiv.style.textAlign = "center";
    errorDiv.style.display = "flex";
    errorDiv.style.alignItems = "center";
    errorDiv.style.justifyContent = "center";
    errorDiv.innerHTML = `<i class="fas fa-exclamation-triangle" style="margin-right:7px;"></i> <span>${msg}</span>`;
    let oldError = document.getElementById('paymentModalError');
    if (oldError) oldError.remove();
    document.getElementById('paymentModalForm').insertBefore(errorDiv, document.getElementById('paymentAmount'));
}

function openServiceModal() {
    if (!selectedInvoice) return;
    const tbody = document.getElementById('serviceModalTable').querySelector('tbody');
    tbody.innerHTML = `
        <tr>
            <td style="word-break:break-word;white-space:pre-line;">${selectedInvoice.medicine_name || ''}</td>
            <td>${selectedInvoice.quantity || ''}</td>
            <td>${formatPeso(selectedInvoice.price || 0)}</td>
        </tr>
    `;
    document.getElementById('serviceModalBg').classList.add('active');
}
function closeServiceModal() {
    document.getElementById('serviceModalBg').classList.remove('active');
}
document.getElementById('serviceModalClose').onclick = closeServiceModal;
document.getElementById('serviceModalBg').onclick = function(e) {
    if (e.target === this) closeServiceModal();
};

function fetchData() {
    fetch('transaction_api.php?all=1')
        .then(response => response.json())
        .then(data => {
            invoiceList = data.current || [];
            statsCache = data.previous || [];
            filteredInvoiceList = invoiceList.slice();
            currentPage = 1;
            renderInvoices(filteredInvoiceList, false);
            renderInvoiceDetails(null);
        });
}

function filterInvoices() {
    const query = (document.getElementById('invoiceSearchInput').value || '').toLowerCase().trim();
    if (!query) {
        filteredInvoiceList = invoiceList.slice();
        renderInvoices(filteredInvoiceList, false);
    } else {
        filteredInvoiceList = invoiceList.filter(inv =>
            (inv.t_number && inv.t_number.toLowerCase().includes(query)) ||
            (inv.pet_owner && inv.pet_owner.toLowerCase().includes(query))
        );
        renderInvoices(filteredInvoiceList, false, true);
    }
    currentPage = 1;
    renderInvoiceDetails(null);
}

document.addEventListener("DOMContentLoaded", function() {
    fetchData();

    const searchInput = document.getElementById('invoiceSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', filterInvoices);
    }
    const searchBtn = document.getElementById('searchBtn');
    if (searchBtn) {
        searchBtn.addEventListener('click', function() {
            filterInvoices();
            if (searchInput) searchInput.focus();
        });
    }
});