<?php
require_once '../config.php';
require_once 'includes/auth.php';
require_once 'includes/paystack_api.php';

$reference = $_GET['reference'] ?? '';

if (empty($reference)) {
    redirect('dashboard.php');
}

$verification = paystackVerifyTransaction($reference);

if (empty($verification['status']) || ($verification['data']['status'] ?? '') !== 'success') {
    $pageTitle = 'Payment Not Confirmed';
    ?>
    <!DOCTYPE html>
    <html><head><meta charset="UTF-8"><title>Payment Not Confirmed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
    <body class="p-5">
        <div class="alert alert-warning">
            We could not confirm this payment. If money was deducted from your account, please contact the
            revenue office with this reference: <strong><?= htmlspecialchars($reference) ?></strong>
        </div>
        <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
    </body></html>
    <?php
    exit;
}

$data = $verification['data'];
$type = $data['metadata']['type'] ?? 'tax_payment';
$channel = $data['channel'] ?? 'online';
$amount = $data['amount'] / 100; // pesewas -> GHS

if ($type === 'wallet_topup') {
    // Avoid double-crediting if the taxpayer refreshes this page
    $existing = $conn->prepare("SELECT id FROM wallet_topups WHERE reference = ?");
    $existing->bind_param("s", $reference);
    $existing->execute();
    if ($existing->get_result()->fetch_assoc()) {
        redirect('wallet.php?topped_up=1');
    }

    $taxpayerId = (int)($data['metadata']['taxpayer_id'] ?? 0);
    if ($taxpayerId <= 0) {
        redirect('wallet.php?error=1');
    }

    $conn->begin_transaction();
    try {
        $insTopup = $conn->prepare("INSERT INTO wallet_topups (taxpayer_id, reference, amount, channel, status) VALUES (?, ?, ?, ?, 'completed')");
        $insTopup->bind_param("isds", $taxpayerId, $reference, $amount, $channel);
        $insTopup->execute();

        $updBalance = $conn->prepare("UPDATE taxpayers SET wallet_balance = wallet_balance + ? WHERE id = ?");
        $updBalance->bind_param("di", $amount, $taxpayerId);
        $updBalance->execute();

        $conn->commit();
        logAudit(null, 'Wallet Top-Up', "Taxpayer #$taxpayerId topped up GHS $amount (ref: $reference)", 'TAXPAYERS');
        redirect('wallet.php?topped_up=1');
    } catch (Exception $e) {
        $conn->rollback();
        redirect('wallet.php?error=1');
    }
}

// --- Otherwise, this is a direct tax-category payment ---

// Avoid double-recording if the taxpayer refreshes this page
$existing = $conn->prepare("SELECT id FROM payments WHERE transaction_id = ?");
$existing->bind_param("s", $reference);
$existing->execute();
if ($existing->get_result()->fetch_assoc()) {
    redirect('dashboard.php?paid=1');
}

$taxpayerId = (int)($data['metadata']['taxpayer_id'] ?? 0);
$categoryId = (int)($data['metadata']['category_id'] ?? 0);
$paymentMethod = $channel === 'mobile_money' ? 'mobile_money' : ($channel === 'card' ? 'card' : 'online');

if ($taxpayerId <= 0 || $categoryId <= 0) {
    redirect('dashboard.php?error=1');
}

// payments.recorded_by requires a valid staff user id (foreign key) — since this
// is a self-service online payment, we attribute it to a super_admin system account.
$sysUser = $conn->query("SELECT id FROM users WHERE role = 'super_admin' LIMIT 1")->fetch_assoc()
        ?? $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc();
$recordedBy = $sysUser['id'] ?? null;

$receipt = generateReceiptNumber();

$stmt = $conn->prepare("
    INSERT INTO payments (receipt_number, transaction_id, taxpayer_id, category_id, amount, tax_amount, total_amount, payment_method, payment_reference, status, approval_status, recorded_by)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', 'approved', ?)
");
$stmt->bind_param("ssiidddssi", $receipt, $reference, $taxpayerId, $categoryId, $amount, $amount, $amount, $paymentMethod, $reference, $recordedBy);
$stmt->execute();

logAudit($recordedBy, 'Online Payment Received', "Receipt: $receipt, Reference: $reference, Amount: GHS $amount", 'PAYMENTS');

redirect('dashboard.php?paid=1');
