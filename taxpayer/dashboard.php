<?php
require_once '../config.php';
require_once 'includes/auth.php';

$stmt = $conn->prepare("SELECT * FROM taxpayers WHERE id = ?");
$stmt->bind_param("i", $_SESSION['taxpayer_id']);
$stmt->execute();
$taxpayer = $stmt->get_result()->fetch_assoc();

if (!$taxpayer) {
    redirect('login.php');
}

// Outstanding invoices
$invStmt = $conn->prepare("SELECT * FROM invoices WHERE taxpayer_id = ? AND status != 'paid' ORDER BY due_date ASC");
$invStmt->bind_param("i", $taxpayer['id']);
$invStmt->execute();
$invoices = $invStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Payment history
$payStmt = $conn->prepare("
    SELECT p.*, c.category_name FROM payments p
    LEFT JOIN tax_categories c ON p.category_id = c.id
    WHERE p.taxpayer_id = ? ORDER BY p.payment_date DESC LIMIT 20
");
$payStmt->bind_param("i", $taxpayer['id']);
$payStmt->execute();
$payments = $payStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Totals — only count payments that have been approved
$totalPaidStmt = $conn->prepare("SELECT COALESCE(SUM(total_amount),0) AS total FROM payments WHERE taxpayer_id = ? AND status = 'completed' AND approval_status = 'approved'");
$totalPaidStmt->bind_param("i", $taxpayer['id']);
$totalPaidStmt->execute();
$totalPaid = $totalPaidStmt->get_result()->fetch_assoc()['total'];

$totalOwedStmt = $conn->prepare("SELECT COALESCE(SUM(balance_amount),0) AS total FROM invoices WHERE taxpayer_id = ? AND status != 'paid'");
$totalOwedStmt->bind_param("i", $taxpayer['id']);
$totalOwedStmt->execute();
$totalOwed = $totalOwedStmt->get_result()->fetch_assoc()['total'];

$welcome = isset($_GET['welcome']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f4f5fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .tp-navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stat-card { background: #fff; border-radius: 14px; padding: 22px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
        .stat-label { font-size: 13px; color: #888; text-transform: uppercase; letter-spacing: 0.04em; }
        .stat-value { font-size: 26px; font-weight: 700; color: #333; }
        .section-card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
        .badge-status { text-transform: capitalize; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark tp-navbar mb-4">
    <div class="container">
        <span class="navbar-brand"><i class="fas fa-landmark me-2"></i>District Assembly &mdash; Taxpayer Portal</span>
        <div>
            <a href="wallet.php" class="btn btn-light btn-sm me-2"><i class="fas fa-wallet me-1"></i> Wallet</a>
            <a href="pay.php" class="btn btn-light btn-sm me-2"><i class="fas fa-credit-card me-1"></i> Make a Payment</a>
            <a href="logout.php" class="btn btn-outline-light btn-sm"><i class="fas fa-right-from-bracket me-1"></i> Logout</a>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <?php if (isset($_GET['paid'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-circle-check me-1"></i> Payment received — thank you! It now appears in your payment history below.
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-warning">
            <i class="fas fa-triangle-exclamation me-1"></i> Something went wrong recording your payment. Please contact the revenue office.
        </div>
    <?php endif; ?>
    <?php if ($welcome): ?>
        <div class="alert alert-success">
            <i class="fas fa-circle-check me-1"></i>
            Welcome! Your Taxpayer Number is <strong><?= htmlspecialchars($_GET['tn'] ?? $taxpayer['taxpayer_number']) ?></strong> &mdash;
            save this, you'll need it to log in.
        </div>
    <?php endif; ?>

    <h2 class="mb-4">Welcome, <?= htmlspecialchars($taxpayer['name']) ?></h2>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Taxpayer Number</div>
                <div class="stat-value" style="font-size:16px;"><?= htmlspecialchars($taxpayer['taxpayer_number']) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Wallet Balance</div>
                <div class="stat-value text-primary">GHS <?= number_format($taxpayer['wallet_balance'], 2) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Total Paid</div>
                <div class="stat-value text-success">GHS <?= number_format($totalPaid, 2) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Outstanding Balance</div>
                <div class="stat-value <?= $totalOwed > 0 ? 'text-danger' : 'text-success' ?>">GHS <?= number_format($totalOwed, 2) ?></div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-5">
            <div class="section-card mb-4">
                <h5 class="mb-3">Profile</h5>
                <p class="mb-1"><strong>Business:</strong> <?= htmlspecialchars($taxpayer['business_name'] ?? '—') ?></p>
                <p class="mb-1"><strong>Phone:</strong> <?= htmlspecialchars($taxpayer['phone']) ?></p>
                <p class="mb-1"><strong>Email:</strong> <?= htmlspecialchars($taxpayer['email'] ?? '—') ?></p>
                <p class="mb-1"><strong>Address:</strong> <?= htmlspecialchars($taxpayer['address_line1']) ?>, <?= htmlspecialchars($taxpayer['city']) ?></p>
                <p class="mb-0"><strong>Status:</strong> <span class="badge bg-secondary badge-status"><?= htmlspecialchars($taxpayer['status']) ?></span></p>
            </div>

            <div class="section-card">
                <h5 class="mb-3">Outstanding Invoices</h5>
                <?php if (empty($invoices)): ?>
                    <p class="text-muted mb-0">No outstanding invoices. You're all caught up.</p>
                <?php else: ?>
                    <?php foreach ($invoices as $inv): ?>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <div>
                                <div class="fw-semibold">#<?= htmlspecialchars($inv['invoice_number']) ?></div>
                                <div class="small text-muted">Due <?= htmlspecialchars($inv['due_date']) ?></div>
                            </div>
                            <div class="text-end">
                                <div class="fw-semibold">GHS <?= number_format($inv['balance_amount'], 2) ?></div>
                                <span class="badge bg-warning text-dark badge-status"><?= htmlspecialchars($inv['status']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-md-7">
            <div class="section-card">
                <h5 class="mb-3">Payment History</h5>
                <?php if (empty($payments)): ?>
                    <p class="text-muted mb-0">No payments recorded yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Receipt #</th>
                                    <th>Category</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Approval</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $p):
                                    $approvalClass = $p['approval_status'] === 'approved' ? 'bg-success'
                                        : ($p['approval_status'] === 'rejected' ? 'bg-danger' : 'bg-warning text-dark'); ?>
                                    <tr>
                                        <td><?= htmlspecialchars($p['receipt_number']) ?></td>
                                        <td><?= htmlspecialchars($p['category_name'] ?? '—') ?></td>
                                        <td>GHS <?= number_format($p['total_amount'], 2) ?></td>
                                        <td class="text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', $p['payment_method'])) ?></td>
                                        <td><?= htmlspecialchars(date('d M Y', strtotime($p['payment_date']))) ?></td>
                                        <td><span class="badge bg-success badge-status"><?= htmlspecialchars($p['status']) ?></span></td>
                                        <td><span class="badge <?= $approvalClass ?> badge-status"><?= htmlspecialchars($p['approval_status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
