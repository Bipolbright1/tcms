<?php
require_once '../config.php';
require_once 'includes/auth.php';
require_once 'includes/paystack_api.php';

$stmt = $conn->prepare("SELECT * FROM taxpayers WHERE id = ?");
$stmt->bind_param("i", $_SESSION['taxpayer_id']);
$stmt->execute();
$taxpayer = $stmt->get_result()->fetch_assoc();

if (!$taxpayer) {
    redirect('login.php');
}

$historyStmt = $conn->prepare("SELECT * FROM wallet_topups WHERE taxpayer_id = ? ORDER BY created_at DESC LIMIT 20");
$historyStmt->bind_param("i", $taxpayer['id']);
$historyStmt->execute();
$topups = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = (float)($_POST['amount'] ?? 0);

    if ($amount < 1) {
        $error = 'Please enter an amount of at least GHS 1.';
    } elseif (empty($taxpayer['email'])) {
        $error = 'Your account has no email on file, which Paystack requires. Please contact the revenue office to add one.';
    } else {
        $metadata = [
            'type' => 'wallet_topup',
            'taxpayer_id' => $taxpayer['id'],
        ];
        $result = paystackInitializeTransaction($taxpayer['email'], $amount, $metadata);

        if (!empty($result['status']) && !empty($result['data']['authorization_url'])) {
            redirect($result['data']['authorization_url']);
        } else {
            $error = 'Could not start top-up: ' . htmlspecialchars($result['message'] ?? 'Unknown error. Check your Paystack test keys in paystack_config.php.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Wallet - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f4f5fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .tp-navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .wallet-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; border-radius: 16px; padding: 28px; }
        .section-card { background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
        .btn-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; color: #fff; font-weight: 600; }
        .btn-purple:hover { color: #fff; opacity: 0.95; }
        .quick-amt { cursor: pointer; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark tp-navbar mb-4">
    <div class="container">
        <span class="navbar-brand"><i class="fas fa-landmark me-2"></i>District Assembly &mdash; Taxpayer Portal</span>
        <a href="dashboard.php" class="btn btn-outline-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back to Dashboard</a>
    </div>
</nav>

<div class="container pb-5">
    <?php if (isset($_GET['topped_up'])): ?>
        <div class="alert alert-success"><i class="fas fa-circle-check me-1"></i> Wallet topped up successfully!</div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-5">
            <div class="wallet-card mb-4">
                <div class="small text-uppercase" style="opacity:0.8;">Wallet Balance</div>
                <div class="display-6 fw-bold">GHS <?= number_format($taxpayer['wallet_balance'], 2) ?></div>
            </div>

            <div class="section-card">
                <h5 class="mb-3">Top Up Wallet</h5>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                <form method="POST" action="wallet.php">
                    <div class="mb-2 d-flex gap-2">
                        <span class="badge bg-light text-dark border quick-amt" onclick="document.getElementById('amt').value=50">GHS 50</span>
                        <span class="badge bg-light text-dark border quick-amt" onclick="document.getElementById('amt').value=100">GHS 100</span>
                        <span class="badge bg-light text-dark border quick-amt" onclick="document.getElementById('amt').value=200">GHS 200</span>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (GHS)</label>
                        <input type="number" step="0.01" min="1" name="amount" id="amt" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-purple w-100">
                        <i class="fas fa-plus me-1"></i> Top Up with Paystack
                    </button>
                </form>
            </div>
        </div>

        <div class="col-md-7">
            <div class="section-card">
                <h5 class="mb-3">Top-Up History</h5>
                <?php if (empty($topups)): ?>
                    <p class="text-muted mb-0">No top-ups yet.</p>
                <?php else: ?>
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Reference</th><th>Amount</th><th>Channel</th><th>Status</th><th>Date</th></tr></thead>
                        <tbody>
                        <?php foreach ($topups as $t): ?>
                            <tr>
                                <td class="small"><?= htmlspecialchars($t['reference']) ?></td>
                                <td>GHS <?= number_format($t['amount'], 2) ?></td>
                                <td class="text-capitalize"><?= htmlspecialchars($t['channel'] ?? '—') ?></td>
                                <td><span class="badge bg-success"><?= htmlspecialchars($t['status']) ?></span></td>
                                <td><?= htmlspecialchars(date('d M Y', strtotime($t['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
