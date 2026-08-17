<?php
require_once '../config.php';
require_once 'includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pay.php');
}

$categoryId = (int)($_POST['category_id'] ?? 0);
$amount = (float)($_POST['amount'] ?? 0);
$taxpayerId = $_SESSION['taxpayer_id'];

if ($categoryId <= 0 || $amount <= 0) {
    redirect('pay.php?error=1');
}

$stmt = $conn->prepare("SELECT wallet_balance FROM taxpayers WHERE id = ?");
$stmt->bind_param("i", $taxpayerId);
$stmt->execute();
$taxpayer = $stmt->get_result()->fetch_assoc();

if (!$taxpayer || $taxpayer['wallet_balance'] < $amount) {
    redirect('pay.php?insufficient=1');
}

$sysUser = $conn->query("SELECT id FROM users WHERE role = 'super_admin' LIMIT 1")->fetch_assoc()
        ?? $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc();
$recordedBy = $sysUser['id'] ?? null;

$conn->begin_transaction();
try {
    $receipt = generateReceiptNumber();
    $reference = 'WALLET-' . strtoupper(uniqid());

    $insPayment = $conn->prepare("
        INSERT INTO payments (receipt_number, transaction_id, taxpayer_id, category_id, amount, tax_amount, total_amount, payment_method, payment_reference, status, approval_status, recorded_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'wallet', ?, 'completed', 'approved', ?)
    ");
    $insPayment->bind_param("ssiidddsi", $receipt, $reference, $taxpayerId, $categoryId, $amount, $amount, $amount, $reference, $recordedBy);
    $insPayment->execute();

    $updBalance = $conn->prepare("UPDATE taxpayers SET wallet_balance = wallet_balance - ? WHERE id = ? AND wallet_balance >= ?");
    $updBalance->bind_param("did", $amount, $taxpayerId, $amount);
    $updBalance->execute();

    if ($updBalance->affected_rows === 0) {
        // Balance changed between check and deduction (e.g. concurrent request) — abort safely
        throw new Exception('Insufficient balance at time of deduction');
    }

    $conn->commit();
    logAudit($recordedBy, 'Wallet Payment', "Receipt: $receipt, Taxpayer #$taxpayerId paid GHS $amount from wallet", 'PAYMENTS');
    redirect('dashboard.php?paid=1');
} catch (Exception $e) {
    $conn->rollback();
    redirect('pay.php?insufficient=1');
}
