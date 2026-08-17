<?php
require_once '../config.php';

if (isset($_SESSION['taxpayer_id'])) {
    redirect('dashboard.php');
}

$error = '';
$success = '';
$step = $_POST['step'] ?? 'verify';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($step === 'verify') {
        $taxpayerNumber = sanitize($_POST['taxpayer_number'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');

        $stmt = $conn->prepare("SELECT id FROM taxpayers WHERE taxpayer_number = ? AND phone = ?");
        $stmt->bind_param("ss", $taxpayerNumber, $phone);
        $stmt->execute();
        $taxpayer = $stmt->get_result()->fetch_assoc();

        if (!$taxpayer) {
            $error = 'No matching taxpayer record found. Check your Taxpayer Number and phone number.';
            $step = 'verify';
        } else {
            $step = 'reset';
            $verifiedId = $taxpayer['id'];
        }
    } elseif ($step === 'reset') {
        $id = intval($_POST['taxpayer_id'] ?? 0);
        $taxpayerNumber = sanitize($_POST['taxpayer_number'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Re-verify identity again at reset time
        $stmt = $conn->prepare("SELECT id FROM taxpayers WHERE id = ? AND taxpayer_number = ? AND phone = ?");
        $stmt->bind_param("iss", $id, $taxpayerNumber, $phone);
        $stmt->execute();
        $taxpayer = $stmt->get_result()->fetch_assoc();

        if (!$taxpayer) {
            $error = 'Verification failed. Please start again.';
            $step = 'verify';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters.';
            $step = 'reset';
            $verifiedId = $id;
        } elseif ($password !== $confirmPassword) {
            $error = 'Passwords do not match.';
            $step = 'reset';
            $verifiedId = $id;
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $upd = $conn->prepare("UPDATE taxpayers SET password_hash = ? WHERE id = ?");
            $upd->bind_param("si", $hash, $id);
            $upd->execute();

            logAudit(null, 'Taxpayer Password Reset', "Taxpayer #$id reset their password", 'TAXPAYERS');
            $success = 'Your password has been reset. You can now log in.';
            $step = 'done';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Taxpayer Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; padding: 20px;
        }
        .card-box { background: white; border-radius: 20px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); padding: 40px; width: 100%; max-width: 420px; }
        .card-header-custom { text-align: center; margin-bottom: 25px; }
        .card-header-custom i { font-size: 46px; color: #667eea; margin-bottom: 12px; display: block; }
        .card-header-custom h2 { color: #333; font-weight: 600; margin-bottom: 4px; }
        .card-header-custom p { color: #666; font-size: 14px; }
        .btn-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; color: #fff; font-weight: 600; }
        .btn-purple:hover { color: #fff; opacity: 0.95; }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
    </style>
</head>
<body>
<div class="card-box">
    <div class="card-header-custom">
        <i class="fas fa-key"></i>
        <h2>Reset Password</h2>
        <p>Taxpayer Portal</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($step === 'verify'): ?>
        <p class="text-muted small">Enter your Taxpayer Number and the phone number on file to verify your identity.</p>
        <form method="POST" action="forgot_password.php">
            <input type="hidden" name="step" value="verify">
            <div class="mb-3">
                <label class="form-label">Taxpayer Number</label>
                <input type="text" name="taxpayer_number" class="form-control" required autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label">Phone Number on File</label>
                <input type="text" name="phone" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-purple w-100">Verify Identity</button>
        </form>

    <?php elseif ($step === 'reset'): ?>
        <p class="text-muted small">Identity verified. Choose a new password.</p>
        <form method="POST" action="forgot_password.php">
            <input type="hidden" name="step" value="reset">
            <input type="hidden" name="taxpayer_id" value="<?= htmlspecialchars($verifiedId) ?>">
            <input type="hidden" name="taxpayer_number" value="<?= htmlspecialchars($_POST['taxpayer_number'] ?? '') ?>">
            <input type="hidden" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
            <div class="mb-3">
                <label class="form-label">New Password</label>
                <input type="password" name="password" class="form-control" required minlength="6" autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label">Confirm New Password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="6">
            </div>
            <button type="submit" class="btn btn-purple w-100">Reset Password</button>
        </form>

    <?php else: ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <a href="login.php" class="btn btn-purple w-100">Go to Login</a>
    <?php endif; ?>

    <p class="text-center mt-3 small">
        <a href="login.php">Back to Login</a>
    </p>
</div>
</body>
</html>
