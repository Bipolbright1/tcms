<?php
require_once 'config.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    redirect($_SESSION['role'] === 'revenue_officer' ? 'officer_dashboard.php' : 'index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        $stmt = $conn->prepare("SELECT id, username, password_hash, full_name, role FROM users WHERE username = ? LIMIT 1");
        if ($stmt === false) {
            $error = 'System error. Please try again later.';
        } else {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['full_name'] = $user['full_name'];

                logAudit($user['id'], 'Login', 'Logged in as ' . $user['role'], 'USERS');
                redirect($user['role'] === 'revenue_officer' ? 'officer_dashboard.php' : 'index.php');
            } else {
                $error = 'Invalid username or password.';
                logAudit(null, 'Failed Login', 'Failed attempt for username: ' . $username, 'USERS');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 20px;
        }
        .login-wrapper {
            width: 100%;
            max-width: 900px;
            display: flex;
            gap: 30px;
            align-items: flex-start;
            flex-wrap: wrap;
            justify-content: center;
        }
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            padding: 40px;
            width: 100%;
            max-width: 430px;
            animation: slideUp 0.5s ease-out;
        }
        .credentials-card {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 20px;
            padding: 30px;
            width: 100%;
            max-width: 380px;
            animation: slideUp 0.6s ease-out;
            color: white;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .login-header { text-align: center; margin-bottom: 30px; }
        .login-header i { font-size: 50px; color: #667eea; margin-bottom: 15px; display: block; }
        .login-header h2 { color: #333; font-weight: 600; margin-bottom: 4px; }
        .login-header p { color: #666; font-size: 14px; }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
        .input-group-text {
            background: #f8f9ff;
            border: 2px solid #e0e0e0;
            border-right: none;
            color: #667eea;
            border-radius: 10px 0 0 10px;
        }
        .form-control {
            border-radius: 0 !important;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-left: none;
            border-right: none;
            transition: all 0.3s;
        }
        .form-control:focus { border-color: #667eea; box-shadow: none; }
        .input-group:focus-within .input-group-text { border-color: #667eea; }
        .input-group:focus-within .form-control { border-color: #667eea; }
        .input-group:focus-within .toggle-pwd { border-color: #667eea; }
        .toggle-pwd {
            cursor: pointer;
            border: 2px solid #e0e0e0;
            border-left: none;
            background: #f8f9ff;
            border-radius: 0 10px 10px 0;
            padding: 0 14px;
            color: #667eea;
            transition: color 0.2s;
        }
        .toggle-pwd:hover { color: #764ba2; }
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 13px;
            color: white;
            font-weight: 600;
            width: 100%;
            font-size: 15px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102,126,234,0.4);
            color: white;
        }
        .alert-danger {
            border-radius: 10px;
            font-size: 14px;
            border: none;
            background: #fff0f0;
            color: #c0392b;
        }
        .credentials-card h5 { font-weight: 700; font-size: 15px; margin-bottom: 18px; }
        .cred-item {
            background: rgba(255,255,255,0.12);
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 12px;
            border: 1px solid rgba(255,255,255,0.2);
        }
        .role-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 3px 8px;
            border-radius: 20px;
            margin-bottom: 8px;
        }
        .badge-admin   { background: #ff6b6b; color: white; }
        .badge-officer { background: #51cf66; color: white; }
        .badge-auditor { background: #339af0; color: white; }
        .cred-row { display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px; }
        .cred-row span:first-child { opacity: 0.75; }
        .cred-row .cred-val {
            font-weight: 600;
            font-family: 'Courier New', monospace;
            background: rgba(255,255,255,0.15);
            padding: 1px 8px;
            border-radius: 4px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .cred-row .cred-val:hover { background: rgba(255,255,255,0.35); }
        .copy-hint { font-size: 11px; opacity: 0.6; margin-top: 14px; text-align: center; }
    </style>
</head>
<body>
<div class="login-wrapper">

    <!-- Login Form -->
    <div class="login-card">
        <div class="login-header">
            <i class="fas fa-landmark"></i>
            <h2>District Assembly</h2>
            <p>Tax Management System</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" autocomplete="off">
            <div class="mb-3">
                <label class="form-label">Username</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" name="username" id="usernameField" class="form-control"
                           placeholder="Enter your username"
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                           required autofocus>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" name="password" id="passwordField"
                           class="form-control" placeholder="Enter your password" required>
                    <span class="toggle-pwd" onclick="togglePassword()" title="Show/hide password">
                        <i class="fas fa-eye" id="eyeIcon"></i>
                    </span>
                </div>
            </div>

            <div class="mb-3 text-end">
                <a href="forgot_password.php" class="small">Forgot password?</a>
            </div>

            <button type="submit" class="btn btn-login">
                <i class="fas fa-sign-in-alt me-2"></i>Sign In
            </button>
        </form>

        <div class="text-center mt-4">
            <small class="text-muted">
                <i class="fas fa-shield-alt me-1"></i>
                Secure login &mdash; District Assembly TCMS
            </small>
        </div>
    </div>

</div>

<script>
    function togglePassword() {
        const field = document.getElementById('passwordField');
        const icon  = document.getElementById('eyeIcon');
        if (field.type === 'password') {
            field.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            field.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
        }
    }

    function fillField(field, value) {
        document.getElementById(field + 'Field').value = value;
    }
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
