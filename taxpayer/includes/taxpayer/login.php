<?php
require_once '../config.php';

if (isset($_SESSION['taxpayer_id'])) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $taxpayerNumber = sanitize($_POST['taxpayer_number'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT id, name, password_hash, status FROM taxpayers WHERE taxpayer_number = ? LIMIT 1");
    $stmt->bind_param("s", $taxpayerNumber);
    $stmt->execute();
    $taxpayer = $stmt->get_result()->fetch_assoc();

    if ($taxpayer && !empty($taxpayer['password_hash']) && password_verify($password, $taxpayer['password_hash'])) {
        if ($taxpayer['status'] === 'suspended') {
            $error = 'Your account is suspended. Please contact the District Assembly revenue office.';
        } else {
            $_SESSION['taxpayer_id'] = $taxpayer['id'];
            $_SESSION['taxpayer_name'] = $taxpayer['name'];

            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $upd = $conn->prepare("UPDATE taxpayers SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?");
            $upd->bind_param("si", $ip, $taxpayer['id']);
            $upd->execute();

            logAudit(null, 'Taxpayer Login', "Taxpayer #{$taxpayer['id']} logged in", 'TAXPAYERS');
            redirect('dashboard.php');
        }
    } else {
        $error = 'Invalid Taxpayer Number or password.';
        logAudit(null, 'Failed Taxpayer Login', "Failed attempt for taxpayer number: $taxpayerNumber", 'TAXPAYERS');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taxpayer Login - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 20px;
        }
        .login-card {
            background: white; border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            padding: 40px; width: 100%; max-width: 420px;
        }
        .login-header { text-align: center; margin-bottom: 25px; }
        .login-header i { font-size: 46px; color: #667eea; margin-bottom: 12px; display: block; }
        .login-header h2 { color: #333; font-weight: 600; margin-bottom: 4px; }
        .login-header p { color: #666; font-size: 14px; }
        .btn-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; color: #fff; font-weight: 600; }
        .btn-purple:hover { color: #fff; opacity: 0.95; }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
    </style>
</head>
<body>
<div class="login-card">
    <div class="login-header">
        <i class="fas fa-landmark"></i>
        <h2>Taxpayer Login</h2>
        <p>District Assembly Tax Management System</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php">
        <div class="mb-3">
            <label class="form-label">Taxpayer Number</label>
            <input type="text" name="taxpayer_number" class="form-control" required autofocus
                   value="<?= htmlspecialchars($_POST['taxpayer_number'] ?? '') ?>">
        </div>
        <div class="mb-4">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-purple w-100">Log In</button>
    </form>
    <p class="text-center mt-3 small"><a href="forgot_password.php">Forgot password?</a></p>
    <p class="text-center mt-1 small">New taxpayer? <a href="register.php">Register here</a></p>
</div>
</body>
</html>
