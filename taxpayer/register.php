<?php
require_once '../config.php';

if (isset($_SESSION['taxpayer_id'])) {
    redirect('dashboard.php');
}

$error = '';
$mode = $_POST['mode'] ?? 'claim'; // 'claim' = existing record, 'new' = brand new taxpayer

function generateTaxpayerNumber() {
    return 'TP-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        if ($mode === 'claim') {
            // Existing taxpayer record, registered in person by a revenue officer, claiming online access
            $taxpayerNumber = sanitize($_POST['taxpayer_number'] ?? '');
            $phone = sanitize($_POST['phone'] ?? '');

            $stmt = $conn->prepare("SELECT id, password_hash FROM taxpayers WHERE taxpayer_number = ? AND phone = ?");
            $stmt->bind_param("ss", $taxpayerNumber, $phone);
            $stmt->execute();
            $taxpayer = $stmt->get_result()->fetch_assoc();

            if (!$taxpayer) {
                $error = 'No matching taxpayer record found. Check your Taxpayer Number and phone number, or register as a new taxpayer instead.';
            } elseif (!empty($taxpayer['password_hash'])) {
                $error = 'This account already has a password set. Please log in instead.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $upd = $conn->prepare("UPDATE taxpayers SET password_hash = ? WHERE id = ?");
                $upd->bind_param("si", $hash, $taxpayer['id']);
                $upd->execute();

                $_SESSION['taxpayer_id'] = $taxpayer['id'];
                logAudit(null, 'Taxpayer Portal Access Claimed', "Taxpayer #{$taxpayer['id']} claimed online access", 'TAXPAYERS');
                redirect('dashboard.php');
            }
        } else {
            // Brand new taxpayer, self-registering
            $name = sanitize($_POST['name'] ?? '');
            $businessName = sanitize($_POST['business_name'] ?? '');
            $phone = sanitize($_POST['phone'] ?? '');
            $email = sanitize($_POST['email'] ?? '');
            $address = sanitize($_POST['address'] ?? '');
            $city = sanitize($_POST['city'] ?? '');

            if (empty($name) || empty($phone) || empty($address) || empty($city)) {
                $error = 'Please fill in all required fields.';
            } else {
                $taxpayerNumber = generateTaxpayerNumber();
                $hash = password_hash($password, PASSWORD_BCRYPT);

                $stmt = $conn->prepare("INSERT INTO taxpayers (taxpayer_number, name, business_name, phone, email, password_hash, address_line1, city, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
                $stmt->bind_param("ssssssss", $taxpayerNumber, $name, $businessName, $phone, $email, $hash, $address, $city);
                $stmt->execute();
                $newId = $conn->insert_id;

                $_SESSION['taxpayer_id'] = $newId;
                logAudit(null, 'New Taxpayer Self-Registration', "New taxpayer registered: $name ($taxpayerNumber)", 'TAXPAYERS');
                redirect('dashboard.php?welcome=1&tn=' . urlencode($taxpayerNumber));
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
    <title>Taxpayer Registration - Tax Management System</title>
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
        .reg-card {
            background: white; border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            padding: 40px; width: 100%; max-width: 520px;
        }
        .reg-header { text-align: center; margin-bottom: 25px; }
        .reg-header i { font-size: 46px; color: #667eea; margin-bottom: 12px; display: block; }
        .reg-header h2 { color: #333; font-weight: 600; margin-bottom: 4px; }
        .reg-header p { color: #666; font-size: 14px; }
        .nav-tabs .nav-link.active { color: #667eea; font-weight: 600; border-color: #667eea #667eea #fff; }
        .nav-tabs .nav-link { color: #666; }
        .btn-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; color: #fff; font-weight: 600; }
        .btn-purple:hover { color: #fff; opacity: 0.95; }
        .form-label { font-weight: 600; color: #444; font-size: 14px; }
    </style>
</head>
<body>
<div class="reg-card">
    <div class="reg-header">
        <i class="fas fa-landmark"></i>
        <h2>Taxpayer Portal</h2>
        <p>Create your online access</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-4" id="regTabs">
        <li class="nav-item">
            <button class="nav-link <?= $mode === 'claim' ? 'active' : '' ?>" data-tab="claim" type="button">
                I Already Have a Taxpayer Number
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link <?= $mode === 'new' ? 'active' : '' ?>" data-tab="new" type="button">
                New Taxpayer
            </button>
        </li>
    </ul>

    <form method="POST" action="register.php">
        <input type="hidden" name="mode" id="modeField" value="<?= htmlspecialchars($mode) ?>">

        <div class="tab-pane" data-pane="claim" style="<?= $mode !== 'claim' ? 'display:none;' : '' ?>">
            <div class="mb-3">
                <label class="form-label">Taxpayer Number</label>
                <input type="text" name="taxpayer_number" class="form-control" placeholder="e.g. TP-20260101-ABC123">
            </div>
            <div class="mb-3">
                <label class="form-label">Phone Number on File</label>
                <input type="text" name="phone" class="form-control">
            </div>
        </div>

        <div class="tab-pane" data-pane="new" style="<?= $mode !== 'new' ? 'display:none;' : '' ?>">
            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input type="text" name="name" class="form-control">
            </div>
            <div class="mb-3">
                <label class="form-label">Business Name (optional)</label>
                <input type="text" name="business_name" class="form-control">
            </div>
            <div class="row g-2 mb-3">
                <div class="col-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control">
                </div>
                <div class="col-6">
                    <label class="form-label">Email (optional)</label>
                    <input type="email" name="email" class="form-control">
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Address</label>
                <input type="text" name="address" class="form-control">
            </div>
            <div class="mb-3">
                <label class="form-label">City / District</label>
                <input type="text" name="city" class="form-control">
            </div>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-6">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required minlength="6">
            </div>
            <div class="col-6">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="6">
            </div>
        </div>

        <button type="submit" class="btn btn-purple w-100">Create Account</button>
    </form>

    <p class="text-center mt-3 small">Already registered online? <a href="login.php">Log in</a></p>
</div>

<script>
document.querySelectorAll('#regTabs .nav-link').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('#regTabs .nav-link').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const tab = btn.dataset.tab;
        document.getElementById('modeField').value = tab;
        document.querySelectorAll('.tab-pane').forEach(p => {
            p.style.display = (p.dataset.pane === tab) ? 'block' : 'none';
        });
    });
});
</script>
</body>
</html>
