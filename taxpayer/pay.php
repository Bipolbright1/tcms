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

$categories = $conn->query("SELECT * FROM tax_categories WHERE is_active = 1 ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $amount = (float)($_POST['amount'] ?? 0);

    if ($categoryId <= 0 || $amount <= 0) {
        $error = 'Please select a category and enter a valid amount.';
    } elseif (empty($taxpayer['email'])) {
        $error = 'Your account has no email on file, which Paystack requires. Please contact the revenue office to add one.';
    } else {
        $metadata = [
            'taxpayer_id' => $taxpayer['id'],
            'category_id' => $categoryId,
        ];
        $result = paystackInitializeTransaction($taxpayer['email'], $amount, $metadata);

        if (!empty($result['status']) && !empty($result['data']['authorization_url'])) {
            redirect($result['data']['authorization_url']);
        } else {
            $error = 'Could not start payment: ' . htmlspecialchars($result['message'] ?? 'Unknown error. Check your Paystack test keys in paystack_config.php.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Make a Payment - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f4f5fb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .tp-navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .pay-card { background: #fff; border-radius: 14px; padding: 28px; box-shadow: 0 4px 14px rgba(0,0,0,0.06); max-width: 480px; margin: 40px auto; }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
        .btn-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; color: #fff; font-weight: 600; }
        .btn-purple:hover { color: #fff; opacity: 0.95; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark tp-navbar mb-4">
    <div class="container">
        <span class="navbar-brand"><i class="fas fa-landmark me-2"></i>District Assembly &mdash; Taxpayer Portal</span>
        <a href="dashboard.php" class="btn btn-outline-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back to Dashboard</a>
    </div>
</nav>

<div class="pay-card">
    <h4 class="mb-3"><i class="fas fa-credit-card me-2"></i>Make a Payment</h4>
    <p class="text-muted small mb-1">Wallet balance: <strong>GHS <?= number_format($taxpayer['wallet_balance'], 2) ?></strong> &mdash; <a href="wallet.php">top up</a></p>
    <p class="text-muted small">Or pay directly by card / Mobile Money via Paystack.</p>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>
    <?php if (isset($_GET['insufficient'])): ?>
        <div class="alert alert-warning">Insufficient wallet balance for that amount. Top up first, or pay directly instead.</div>
    <?php endif; ?>

    <?php if (empty($categories)): ?>
        <p class="text-muted">No tax categories are currently available. Please contact the revenue office.</p>
    <?php else: ?>
        <form method="POST" id="payForm" action="pay.php">
            <div class="mb-3">
                <label class="form-label">Tax Category</label>
                <select name="category_id" id="categorySelect" class="form-select" required>
                    <option value="">Select category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" data-amount="<?= htmlspecialchars($cat['amount']) ?>">
                            <?= htmlspecialchars($cat['category_name']) ?>
                            <?= $cat['amount'] ? ' (GHS ' . number_format($cat['amount'], 2) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-4">
                <label class="form-label">Amount (GHS)</label>
                <input type="number" step="0.01" min="1" name="amount" id="amountField" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-purple w-100 mb-2">
                <i class="fas fa-lock me-1"></i> Pay Now with Paystack
            </button>
            <button type="submit" formaction="pay_from_wallet.php" class="btn btn-outline-secondary w-100">
                <i class="fas fa-wallet me-1"></i> Pay from Wallet
            </button>
        </form>
    <?php endif; ?>
</div>

<script>
    // Prefill the amount field when a category with a fixed amount is chosen
    document.getElementById('categorySelect')?.addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        const amount = selected.getAttribute('data-amount');
        if (amount) {
            document.getElementById('amountField').value = amount;
        }
    });
</script>
</body>
</html>
