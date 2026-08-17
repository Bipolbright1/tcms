<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

// This page is for revenue officers only — other roles use the full admin dashboard
if ($_SESSION['role'] !== 'revenue_officer') {
    redirect('index.php');
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Officer Dashboard - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f4f5fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .top-navbar { background: #1e3a5f; }
        .stat-card { background: #fff; border-radius: 14px; padding: 22px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
        .stat-label { font-size: 13px; color: #888; text-transform: uppercase; letter-spacing: 0.04em; }
        .stat-value { font-size: 26px; font-weight: 700; color: #333; }
        .content-card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .badge-status { text-transform: capitalize; }
        .floating-alert { position: fixed; top: 20px; right: 20px; z-index: 2000; min-width: 300px; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark top-navbar mb-4">
    <div class="container-fluid">
        <span class="navbar-brand"><i class="fas fa-landmark me-2"></i>District Assembly &mdash; Officer Dashboard</span>
        <div class="d-flex align-items-center gap-3">
            <span class="text-white"><i class="fas fa-user me-1"></i><?= htmlspecialchars($full_name) ?> (Revenue Officer)</span>
            <a href="logout.php" class="btn btn-outline-light btn-sm"><i class="fas fa-right-from-bracket me-1"></i> Logout</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-label">Payments Recorded Today</div>
                <div class="stat-value" id="statTodayCount">—</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-label">Collected Today</div>
                <div class="stat-value text-success" id="statTodayAmount">—</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-label">Total Recorded by Me</div>
                <div class="stat-value" id="statMyTotal">—</div>
            </div>
        </div>
    </div>

    <div class="content-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0"><i class="fas fa-users me-2"></i>Taxpayers</h4>
            <button class="btn btn-primary" onclick="showAddTaxpayerModal()">
                <i class="fas fa-user-plus me-2"></i>Register Walk-In Taxpayer
            </button>
        </div>
        <input type="text" id="taxpayerSearch" class="form-control mb-3" placeholder="Search by name, phone, or taxpayer number...">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Taxpayer #</th>
                        <th>Name</th>
                        <th>Business</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="taxpayersList"></tbody>
            </table>
        </div>
    </div>

    <div class="content-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0"><i class="fas fa-money-bill-wave me-2"></i>My Recorded Payments</h4>
            <button class="btn btn-primary" onclick="showAddPaymentModal()">
                <i class="fas fa-plus me-2"></i>Record Payment
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Taxpayer</th>
                        <th>Amount</th>
                        <th>Category</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Approval</th>
                    </tr>
                </thead>
                <tbody id="myPaymentsList"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Taxpayer Modal -->
<div class="modal fade" id="addTaxpayerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Register Walk-In Taxpayer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="taxpayerForm">
                    <div class="mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" class="form-control" id="taxpayerName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Business Name</label>
                        <input type="text" class="form-control" id="taxpayerBusiness">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number *</label>
                        <input type="tel" class="form-control" id="taxpayerPhone" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" id="taxpayerEmail">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" id="taxpayerAddress" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">City *</label>
                        <input type="text" class="form-control" id="taxpayerCity" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="submitTaxpayerBtn" onclick="addTaxpayer()">
                    <span class="btn-text">Register Taxpayer</span>
                    <span class="btn-spinner spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Record Payment Modal -->
<div class="modal fade" id="addPaymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="paymentForm">
                    <div class="mb-3">
                        <label class="form-label">Taxpayer *</label>
                        <select class="form-control" id="paymentTaxpayer" required>
                            <option value="">Select Taxpayer</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tax Category *</label>
                        <select class="form-control" id="paymentCategory" required>
                            <option value="">Select Category</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (₵) *</label>
                        <input type="number" step="0.01" class="form-control" id="paymentAmount" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Method</label>
                        <select class="form-control" id="paymentMethod">
                            <option value="cash">Cash</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" id="paymentNotes" rows="2"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="submitPaymentBtn" onclick="addPayment()">
                    <span class="btn-text">Record Payment</span>
                    <span class="btn-spinner spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const myUserId = <?= json_encode($user_id) ?>;
    let allTaxpayers = [];
    let allMyPayments = [];

    function loadTaxpayers() {
        $.get('index.php?action=get_taxpayers', function(data) {
            allTaxpayers = data;
            renderTaxpayers(data);
        });
    }

    function renderTaxpayers(data) {
        let html = '';
        data.forEach(t => {
            const statusBadge = t.status === 'active' ? '<span class="badge bg-success">Active</span>'
                : t.status === 'suspended' ? '<span class="badge bg-danger">Suspended</span>'
                : t.status === 'inactive' ? '<span class="badge bg-secondary">Inactive</span>'
                : '<span class="badge bg-warning text-dark">Pending</span>';
            html += `<tr>
                <td class="small">${t.taxpayer_number}</td>
                <td>${t.name}</td>
                <td>${t.business_name || '-'}</td>
                <td>${t.phone}</td>
                <td>${statusBadge}</td>
                <td><button class="btn btn-sm btn-outline-primary" onclick="quickRecordPayment(${t.id})">Record Payment</button></td>
            </tr>`;
        });
        $('#taxpayersList').html(html || '<tr><td colspan="6" class="text-center text-muted">No taxpayers found.</td></tr>');
    }

    $('#taxpayerSearch').on('input', function() {
        const q = $(this).val().toLowerCase();
        renderTaxpayers(allTaxpayers.filter(t =>
            t.name.toLowerCase().includes(q) ||
            (t.taxpayer_number || '').toLowerCase().includes(q) ||
            (t.phone || '').toLowerCase().includes(q)
        ));
    });

    function loadMyPayments() {
        $.get('index.php?action=get_payments', function(data) {
            allMyPayments = data.filter(p => String(p.recorded_by) === String(myUserId));

            let html = '';
            let todayCount = 0, todayAmount = 0, myTotal = 0;
            const todayStr = new Date().toDateString();

            allMyPayments.forEach(p => {
                const approvalBadge = p.approval_status === 'approved' ? '<span class="badge bg-success">Approved</span>'
                    : p.approval_status === 'rejected' ? '<span class="badge bg-danger">Rejected</span>'
                    : '<span class="badge bg-warning text-dark">Pending</span>';

                html += `<tr>
                    <td class="small">${p.receipt_number}</td>
                    <td>${p.taxpayer_name}</td>
                    <td>₵${parseFloat(p.amount).toFixed(2)}</td>
                    <td>${p.category_name}</td>
                    <td class="text-capitalize">${(p.payment_method || '').replace('_',' ')}</td>
                    <td>${new Date(p.payment_date).toLocaleDateString()}</td>
                    <td>${approvalBadge}</td>
                </tr>`;

                myTotal += parseFloat(p.amount);
                if (new Date(p.payment_date).toDateString() === todayStr) {
                    todayCount++;
                    todayAmount += parseFloat(p.amount);
                }
            });

            $('#myPaymentsList').html(html || '<tr><td colspan="7" class="text-center text-muted">You haven\'t recorded any payments yet.</td></tr>');
            $('#statTodayCount').text(todayCount);
            $('#statTodayAmount').text('₵' + todayAmount.toFixed(2));
            $('#statMyTotal').text('₵' + myTotal.toFixed(2));
        });
    }

    function showAddTaxpayerModal() {
        $('#taxpayerForm')[0].reset();
        new bootstrap.Modal(document.getElementById('addTaxpayerModal')).show();
    }

    function addTaxpayer() {
        const name = $('#taxpayerName').val().trim();
        const phone = $('#taxpayerPhone').val().trim();
        const city = $('#taxpayerCity').val().trim();

        if (!name || !phone || !city) {
            showAlert('Please fill in all required fields (Name, Phone, City).', 'danger');
            return;
        }

        let data = {
            add_taxpayer: true,
            name: name,
            business: $('#taxpayerBusiness').val(),
            phone: phone,
            email: $('#taxpayerEmail').val(),
            address: $('#taxpayerAddress').val(),
            city: city
        };

        const $btn = $('#submitTaxpayerBtn');
        setButtonLoading($btn, true);

        $.post('index.php', data, function(response) {
            if (response.success) {
                bootstrap.Modal.getInstance(document.getElementById('addTaxpayerModal')).hide();
                loadTaxpayers();
                showAlert(response.message, 'success');
            } else {
                showAlert(response.message, 'danger');
            }
        }, 'json')
        .fail(function() {
            showAlert('Could not reach the server. Please try again.', 'danger');
        })
        .always(function() {
            setButtonLoading($btn, false);
        });
    }

    function showAddPaymentModal() {
        $.get('index.php?action=get_taxpayers', function(taxpayers) {
            let options = '<option value="">Select Taxpayer</option>';
            taxpayers.forEach(t => {
                options += `<option value="${t.id}">${t.name}</option>`;
            });
            $('#paymentTaxpayer').html(options);
        });

        $.get('index.php?action=get_categories', function(categories) {
            let options = '<option value="">Select Category</option>';
            categories.forEach(c => {
                options += `<option value="${c.id}" data-amount="${c.amount}">${c.category_name} (₵${c.amount})</option>`;
            });
            $('#paymentCategory').html(options);
        });

        $('#paymentForm')[0].reset();
        new bootstrap.Modal(document.getElementById('addPaymentModal')).show();
    }

    function quickRecordPayment(taxpayerId) {
        showAddPaymentModal();
        setTimeout(() => $('#paymentTaxpayer').val(taxpayerId), 300);
    }

    $(document).on('change', '#paymentCategory', function() {
        let amount = $(this).find(':selected').data('amount');
        if (amount) $('#paymentAmount').val(amount);
    });

    function addPayment() {
        const taxpayer_id = $('#paymentTaxpayer').val();
        const category_id = $('#paymentCategory').val();
        const amount = $('#paymentAmount').val();

        if (!taxpayer_id || !category_id || amount === '' || isNaN(amount)) {
            showAlert('Please select a taxpayer, category, and enter a valid amount.', 'danger');
            return;
        }

        let data = {
            add_payment: true,
            taxpayer_id: taxpayer_id,
            category_id: category_id,
            amount: amount,
            method: $('#paymentMethod').val(),
            notes: $('#paymentNotes').val()
        };

        const $btn = $('#submitPaymentBtn');
        setButtonLoading($btn, true);

        $.post('index.php', data, function(response) {
            if (response.success) {
                bootstrap.Modal.getInstance(document.getElementById('addPaymentModal')).hide();
                loadMyPayments();
                showAlert(response.message + ' - Receipt: ' + response.receipt, 'success');
            } else {
                showAlert(response.message, 'danger');
            }
        }, 'json')
        .fail(function() {
            showAlert('Could not reach the server. Please try again.', 'danger');
        })
        .always(function() {
            setButtonLoading($btn, false);
        });
    }

    function setButtonLoading($btn, isLoading) {
        $btn.prop('disabled', isLoading);
        $btn.find('.btn-text').toggleClass('d-none', isLoading);
        $btn.find('.btn-spinner').toggleClass('d-none', !isLoading);
    }

    function showAlert(message, type) {
        let alertDiv = $(`
            <div class="alert alert-${type} alert-dismissible fade show floating-alert" role="alert">
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `);
        $('body').append(alertDiv);
        setTimeout(() => alertDiv.remove(), 5000);
    }

    $(document).ready(function() {
        loadTaxpayers();
        loadMyPayments();
    });
</script>
</body>
</html>
