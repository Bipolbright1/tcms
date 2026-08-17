<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'];

// Officers get their own simpler dashboard, not the full admin one
if ($role === 'revenue_officer' && !isset($_GET['action']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('officer_dashboard.php');
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'get_dashboard_stats':
            $stats = [];
            
            // Check if taxpayers table is empty; seed demo data if so
            $result = $conn->query("SELECT COUNT(*) as count FROM taxpayers");
            $row = $result->fetch_assoc();
            if ($row['count'] == 0) {
                createDemoData($conn);
            }
            
            // Total taxpayers
            $result = $conn->query("SELECT COUNT(*) as count FROM taxpayers WHERE status='active'");
            $stats['total_taxpayers'] = $result->fetch_assoc()['count'];
            
            // Total payments
            $result = $conn->query("SELECT COUNT(*) as count, SUM(amount) as total FROM payments");
            $row = $result->fetch_assoc();
            $stats['total_payments'] = $row['count'];
            $stats['total_revenue'] = $row['total'] ?? 0;
            
            // Total categories
            $result = $conn->query("SELECT COUNT(*) as count FROM tax_categories");
            $stats['total_categories'] = $result->fetch_assoc()['count'];
            
            // Recent payments
            $recent = $conn->query("
                SELECT p.*, t.name as taxpayer_name, c.category_name 
                FROM payments p
                JOIN taxpayers t ON p.taxpayer_id = t.id
                JOIN tax_categories c ON p.category_id = c.id
                ORDER BY p.payment_date DESC LIMIT 5
            ");
            $stats['recent_payments'] = [];
            while ($row = $recent->fetch_assoc()) {
                $stats['recent_payments'][] = $row;
            }
            
            echo json_encode($stats);
            break;
            
        case 'get_taxpayers':
            $result = $conn->query("SELECT * FROM taxpayers ORDER BY created_at DESC");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;
            
        case 'get_users':
            if (!in_array($role, ['admin', 'super_admin'], true)) {
                echo json_encode(['error' => 'Not authorized']);
                break;
            }
            $result = $conn->query("SELECT id, username, email, full_name, role, department, phone, is_active, created_at FROM users ORDER BY created_at DESC");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;

        case 'get_categories':
            $result = $conn->query("SELECT * FROM tax_categories ORDER BY category_name");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;
            
        case 'get_payments':
            $result = $conn->query("
                SELECT p.*, t.name as taxpayer_name, c.category_name 
                FROM payments p
                JOIN taxpayers t ON p.taxpayer_id = t.id
                JOIN tax_categories c ON p.category_id = c.id
                ORDER BY p.payment_date DESC
            ");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;

        case 'get_wallet_topups':
            $result = $conn->query("
                SELECT w.*, t.name AS taxpayer_name, t.taxpayer_number
                FROM wallet_topups w
                JOIN taxpayers t ON w.taxpayer_id = t.id
                ORDER BY w.created_at DESC
            ");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;
            
        case 'get_audit_logs':
            $result = $conn->query("
                SELECT a.*, COALESCE(u.full_name, 'Unknown User') as full_name 
                FROM audit_logs a
                LEFT JOIN users u ON a.user_id = u.id
                ORDER BY a.created_at DESC LIMIT 50
            ");
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            echo json_encode($data);
            break;
    }
    exit();
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    header('Content-Type: application/json');
    
    if (isset($_POST['add_taxpayer'])) {
        $name = sanitize($_POST['name'] ?? '');
        $business = sanitize($_POST['business'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $city = sanitize($_POST['city'] ?? '');

        if ($name === '' || $phone === '' || $city === '') {
            echo json_encode(['success' => false, 'message' => 'Name, phone, and city are required']);
            exit();
        }

        // taxpayer_number is required and unique — auto-generate one
        $taxpayerNumber = 'TP-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));

        $stmt = $conn->prepare("INSERT INTO taxpayers (taxpayer_number, name, business_name, phone, email, address_line1, city, status, registered_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("sssssssi", $taxpayerNumber, $name, $business, $phone, $email, $address, $city, $user_id);

        if ($stmt->execute()) {
            logAudit($user_id, "Added taxpayer", "Name: $name, Taxpayer #: $taxpayerNumber", 'TAXPAYERS');
            echo json_encode(['success' => true, 'message' => "Taxpayer added successfully (Taxpayer #: $taxpayerNumber)"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error adding taxpayer: ' . $stmt->error]);
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['add_category'])) {
        $name = sanitize($_POST['name'] ?? '');
        $amount = floatval($_POST['amount'] ?? 0);
        $description = sanitize($_POST['description'] ?? '');
        $frequency = sanitize($_POST['frequency'] ?? '');

        if ($name === '' || $amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Category name and a valid amount are required']);
            exit();
        }

        // category_code is required and unique — auto-generate one
        $categoryCode = 'CAT-' . strtoupper(substr(uniqid(), -6));

        $stmt = $conn->prepare("INSERT INTO tax_categories (category_code, category_name, amount, description, frequency) VALUES (?, ?, ?, ?, ?)");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("ssdss", $categoryCode, $name, $amount, $description, $frequency);

        if ($stmt->execute()) {
            logAudit($user_id, "Added category", "Category: $name", 'CATEGORIES');
            echo json_encode(['success' => true, 'message' => 'Category added successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error adding category: ' . $stmt->error]);
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['add_payment'])) {
        $taxpayer_id = intval($_POST['taxpayer_id'] ?? 0);
        $category_id = intval($_POST['category_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $method = sanitize($_POST['method'] ?? '');
        $notes = sanitize($_POST['notes'] ?? '');

        if ($taxpayer_id <= 0 || $category_id <= 0 || $amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Taxpayer, category, and a valid amount are required']);
            exit();
        }

        $receipt = generateReceiptNumber();

        // tax_amount and total_amount are required by the schema; no penalty/interest
        // logic exists yet, so both simply match the entered amount for now.
        // New payments start as Pending until an admin/super_admin approves them.
        $stmt = $conn->prepare("INSERT INTO payments (receipt_number, taxpayer_id, category_id, amount, tax_amount, total_amount, payment_method, notes, recorded_by, approval_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("siidddssi", $receipt, $taxpayer_id, $category_id, $amount, $amount, $amount, $method, $notes, $user_id);

        if ($stmt->execute()) {
            logAudit($user_id, "Recorded payment", "Receipt: $receipt, Amount: $amount", 'PAYMENTS');
            echo json_encode(['success' => true, 'message' => 'Payment recorded successfully — pending approval', 'receipt' => $receipt]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error recording payment: ' . $stmt->error]);
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['delete_taxpayer'])) {
        $id = intval($_POST['id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM taxpayers WHERE id = ?");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            logAudit($user_id, "Deleted taxpayer", "ID: $id", 'TAXPAYERS');
            echo json_encode(['success' => true, 'message' => 'Taxpayer deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error deleting taxpayer: ' . $stmt->error]);
        }
        $stmt->close();
    }

    elseif (isset($_POST['delete_category'])) {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid category ID']);
            exit();
        }
        $stmt = $conn->prepare("DELETE FROM tax_categories WHERE id = ?");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            logAudit($user_id, "Deleted category", "ID: $id", 'CATEGORIES');
            echo json_encode(['success' => true, 'message' => 'Category deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error deleting category: ' . $stmt->error]);
        }
        $stmt->close();
    }

    elseif (isset($_POST['set_payment_approval'])) {
        // Only admin / super_admin may approve or reject a pending payment
        if (!in_array($role, ['admin', 'super_admin'], true)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to approve payments.']);
            exit();
        }

        $paymentId = intval($_POST['payment_id'] ?? 0);
        $decision = sanitize($_POST['decision'] ?? ''); // 'approved' or 'rejected'

        if ($paymentId <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid request.']);
            exit();
        }

        $stmt = $conn->prepare("UPDATE payments SET approval_status = ?, approved_by = ?, approved_at = NOW() WHERE id = ? AND approval_status = 'pending'");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("sii", $decision, $user_id, $paymentId);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                logAudit($user_id, ucfirst($decision) . " payment", "Payment ID: $paymentId", 'PAYMENTS');
                echo json_encode(['success' => true, 'message' => "Payment $decision successfully"]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Payment was not pending (already decided, or does not exist).']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating payment: ' . $stmt->error]);
        }
        $stmt->close();
    }

    elseif (isset($_POST['verify_taxpayer'])) {
        // Only admin / super_admin may verify and activate a pending taxpayer
        if (!in_array($role, ['admin', 'super_admin'], true)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to verify taxpayers.']);
            exit();
        }

        $taxpayerId = intval($_POST['taxpayer_id'] ?? 0);
        if ($taxpayerId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid taxpayer ID.']);
            exit();
        }

        $vstmt = $conn->prepare("UPDATE taxpayers SET status = 'active', verified_at = NOW() WHERE id = ? AND status = 'pending'");
        if ($vstmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $vstmt->bind_param("i", $taxpayerId);

        if ($vstmt->execute()) {
            if ($vstmt->affected_rows > 0) {
                logAudit($user_id, 'Verified taxpayer', "Taxpayer ID: $taxpayerId activated", 'TAXPAYERS');
                echo json_encode(['success' => true, 'message' => 'Taxpayer verified and activated']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Taxpayer was not pending (already verified, or does not exist).']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Error verifying taxpayer: ' . $vstmt->error]);
        }
        $vstmt->close();
    }

    elseif (isset($_POST['add_user'])) {
        // Only admin / super_admin may create staff accounts
        if (!in_array($role, ['admin', 'super_admin'], true)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to add staff.']);
            exit();
        }

        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $fullName = sanitize($_POST['full_name'] ?? '');
        $newRole = sanitize($_POST['new_role'] ?? '');
        $department = sanitize($_POST['department'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';

        $allowedRoles = ['revenue_officer', 'auditor', 'viewer', 'admin', 'super_admin'];
        // Only a super_admin may create another admin or super_admin account
        if (in_array($newRole, ['admin', 'super_admin'], true) && $role !== 'super_admin') {
            echo json_encode(['success' => false, 'message' => 'Only a super admin can create admin-level accounts.']);
            exit();
        }

        if ($username === '' || $email === '' || $fullName === '' || !in_array($newRole, $allowedRoles, true)) {
            echo json_encode(['success' => false, 'message' => 'Please fill in all required fields with a valid role.']);
            exit();
        }
        if (strlen($password) < 6) {
            echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters.']);
            exit();
        }

        $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $checkStmt->bind_param("ss", $username, $email);
        $checkStmt->execute();
        if ($checkStmt->get_result()->fetch_assoc()) {
            echo json_encode(['success' => false, 'message' => 'A staff account with that username or email already exists.']);
            exit();
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, full_name, role, department, phone) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt === false) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
            exit();
        }
        $stmt->bind_param("sssssss", $username, $email, $hash, $fullName, $newRole, $department, $phone);

        if ($stmt->execute()) {
            logAudit($user_id, 'Added staff account', "Username: $username, Role: $newRole", 'USERS');
            echo json_encode(['success' => true, 'message' => 'Staff account created successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error creating account: ' . $stmt->error]);
        }
        $stmt->close();
    }

    elseif (isset($_POST['toggle_user_active'])) {
        if (!in_array($role, ['admin', 'super_admin'], true)) {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to do this.']);
            exit();
        }

        $targetId = intval($_POST['target_id'] ?? 0);
        if ($targetId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
            exit();
        }
        if ($targetId === $user_id) {
            echo json_encode(['success' => false, 'message' => 'You cannot deactivate your own account.']);
            exit();
        }

        $stmt = $conn->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ?");
        $stmt->bind_param("i", $targetId);
        if ($stmt->execute()) {
            logAudit($user_id, 'Toggled staff active status', "User ID: $targetId", 'USERS');
            echo json_encode(['success' => true, 'message' => 'Staff status updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating status: ' . $stmt->error]);
        }
        $stmt->close();
    }

    elseif (isset($_POST['delete_user'])) {
        if ($role !== 'super_admin') {
            echo json_encode(['success' => false, 'message' => 'Only a super admin can delete staff accounts.']);
            exit();
        }

        $targetId = intval($_POST['target_id'] ?? 0);
        if ($targetId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
            exit();
        }
        if ($targetId === $user_id) {
            echo json_encode(['success' => false, 'message' => 'You cannot delete your own account.']);
            exit();
        }

        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $targetId);
        if ($stmt->execute()) {
            logAudit($user_id, 'Deleted staff account', "User ID: $targetId", 'USERS');
            echo json_encode(['success' => true, 'message' => 'Staff account deleted']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error deleting account: ' . $stmt->error]);
        }
        $stmt->close();
    }

    exit();
}

// Function to create demo data if tables are empty
function createDemoData($conn) {
    // Add demo categories if none exist
    $result = $conn->query("SELECT COUNT(*) as count FROM tax_categories");
    if ($result->fetch_assoc()['count'] == 0) {
        $categories = [
            ['Property Tax', 500.00, 'Annual property tax', 'yearly'],
            ['Market Toll', 10.00, 'Daily market fee', 'daily'],
            ['Business Operating Permit', 200.00, 'Annual business permit', 'yearly'],
            ['Sanitation Fee', 20.00, 'Monthly sanitation fee', 'monthly']
        ];
        
        $stmt = $conn->prepare("INSERT INTO tax_categories (category_name, amount, description, frequency) VALUES (?, ?, ?, ?)");
        foreach ($categories as $cat) {
            $stmt->bind_param("sdss", $cat[0], $cat[1], $cat[2], $cat[3]);
            $stmt->execute();
        }
    }
    
    // Add demo taxpayers if none exist
    $result = $conn->query("SELECT COUNT(*) as count FROM taxpayers");
    if ($result->fetch_assoc()['count'] == 0) {
        $taxpayers = [
            ['James Kofi', 'Kofi Foods', '0234556677', 'james@kofifoods.com', 'Accra Central'],
            ['Ama Serwaa', 'Serwaa Boutique', '0245566778', 'ama@serwaa.com', 'Kumasi Market'],
            ['Kwame Asante', 'Asante Farms', '0278899001', 'kwame@asantefarms.com', 'Eastern Region']
        ];
        
        $stmt = $conn->prepare("INSERT INTO taxpayers (name, business_name, phone, email, address, city) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($taxpayers as $tp) {
            $city = 'Accra'; // default city
            $stmt->bind_param("ssssss", $tp[0], $tp[1], $tp[2], $tp[3], $tp[4], $city);
            $stmt->execute();
        }
    }
    
    // Add demo payments if none exist
    $result = $conn->query("SELECT COUNT(*) as count FROM payments");
    if ($result->fetch_assoc()['count'] == 0) {
        $payments = [
            [1, 1, 500.00, 'cash', 'Annual property tax'],
            [2, 2, 10.00, 'mobile_money', 'Daily market toll'],
            [3, 3, 200.00, 'bank_transfer', 'Business permit']
        ];
        
        $stmt = $conn->prepare("INSERT INTO payments (receipt_number, taxpayer_id, category_id, amount, payment_method, notes, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($payments as $p) {
            $receipt = 'RCP-' . date('Ymd') . '-' . strtoupper(uniqid());
            $stmt->bind_param("siidssi", $receipt, $p[0], $p[1], $p[2], $p[3], $p[4], 1);
            $stmt->execute();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1e3c72;
            --secondary-color: #2a5298;
            --accent-color: #ffd700;
        }
        
        body {
            background: #f4f7fc;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            padding: 15px 0;
        }
        
        .navbar-brand {
            font-size: 1.5rem;
            font-weight: 600;
            color: white !important;
        }
        
        .navbar-brand i {
            color: var(--accent-color);
            margin-right: 10px;
        }
        
        .user-info {
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .user-info i {
            font-size: 1.2rem;
        }
        
        .sidebar {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            height: calc(100vh - 100px);
            position: sticky;
            top: 80px;
        }
        
        .sidebar-btn {
            width: 100%;
            text-align: left;
            padding: 12px 15px;
            margin-bottom: 8px;
            border: none;
            border-radius: 10px;
            background: transparent;
            color: #555;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .sidebar-btn:hover {
            background: var(--primary-color);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar-btn i {
            margin-right: 10px;
            width: 20px;
        }
        
        .sidebar-btn.active {
            background: var(--primary-color);
            color: white;
        }
        
        .content-area {
            padding: 20px;
            min-height: calc(100vh - 100px);
        }
        
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            display: none;
        }
        
        .content-card.active {
            display: block;
            animation: fadeIn 0.5s ease-out;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .stat-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: var(--accent-color);
        }
        
        .stat-card h3 {
            font-size: 2rem;
            margin-bottom: 5px;
        }
        
        .badge-receipt {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 5px 10px;
            border-radius: 20px;
            font-family: monospace;
        }
        
        .floating-alert {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            animation: slideInRight 0.3s ease-out;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @media print {
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark no-print">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-landmark"></i>
                District Assembly Tax System
            </a>
            <div class="user-info">
                <i class="fas fa-user-circle"></i>
                <span><?php echo htmlspecialchars($full_name); ?> (<?php echo ucfirst($role); ?>)</span>
                <a href="logout.php" class="btn btn-sm btn-outline-light ms-3">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 no-print">
                <div class="sidebar">
                    <button class="sidebar-btn active" onclick="showSection('dashboard')">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </button>
                    <button class="sidebar-btn" onclick="showSection('taxpayers')">
                        <i class="fas fa-users"></i> Taxpayers
                    </button>
                    <button class="sidebar-btn" onclick="showSection('categories')">
                        <i class="fas fa-tags"></i> Tax Categories
                    </button>
                    <button class="sidebar-btn" onclick="showSection('payments')">
                        <i class="fas fa-money-bill-wave"></i> Payments
                    </button>
                    <button class="sidebar-btn" onclick="showSection('wallet-topups')">
                        <i class="fas fa-wallet"></i> Wallet Top-Ups
                    </button>
                    <?php if (in_array($role, ['admin', 'super_admin'], true)): ?>
                    <button class="sidebar-btn" onclick="showSection('staff')">
                        <i class="fas fa-user-tie"></i> Manage Staff
                    </button>
                    <?php endif; ?>
                    <button class="sidebar-btn" onclick="showSection('reports')">
                        <i class="fas fa-chart-bar"></i> Reports
                    </button>
                    <?php if ($role == 'admin'): ?>
                    <button class="sidebar-btn" onclick="showSection('audit')">
                        <i class="fas fa-history"></i> Audit Logs
                    </button>
                    <?php endif; ?>
                    <hr>
                    <button class="sidebar-btn" onclick="window.print()">
                        <i class="fas fa-print"></i> Print Page
                    </button>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="content-area">
                    <!-- Dashboard Section -->
                    <div id="dashboard" class="content-card active">
                        <h3 class="mb-4"><i class="fas fa-tachometer-alt me-2"></i>Dashboard Overview</h3>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <i class="fas fa-users"></i>
                                    <h3 id="totalTaxpayers">0</h3>
                                    <p>Total Taxpayers</p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <i class="fas fa-tags"></i>
                                    <h3 id="totalCategories">0</h3>
                                    <p>Tax Categories</p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <i class="fas fa-credit-card"></i>
                                    <h3 id="totalPayments">0</h3>
                                    <p>Total Payments</p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <i class="fas fa-chart-line"></i>
                                    <h3 id="totalRevenue">₵0</h3>
                                    <p>Total Revenue</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0">Recent Payments</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Receipt</th>
                                                        <th>Taxpayer</th>
                                                        <th>Amount</th>
                                                        <th>Category</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="recentPayments">
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Taxpayers Section -->
                    <div id="taxpayers" class="content-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h3><i class="fas fa-users me-2"></i>Taxpayers Management</h3>
                            <button class="btn btn-primary" onclick="showAddTaxpayerModal()">
                                <i class="fas fa-plus me-2"></i>Add Taxpayer
                            </button>
                        </div>
                        
                        <div class="table-container">
                            <table class="table table-hover" id="taxpayersTable">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Business</th>
                                        <th>Phone</th>
                                        <th>Email</th>
                                        <th>Registration Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="taxpayersList">
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Categories Section -->
                    <div id="categories" class="content-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h3><i class="fas fa-tags me-2"></i>Tax Categories</h3>
                            <button class="btn btn-primary" onclick="showAddCategoryModal()">
                                <i class="fas fa-plus me-2"></i>Add Category
                            </button>
                        </div>
                        
                        <div class="table-container">
                            <table class="table table-hover" id="categoriesTable">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Category</th>
                                        <th>Amount (₵)</th>
                                        <th>Frequency</th>
                                        <th>Description</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="categoriesList">
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Payments Section -->
                    <div id="payments" class="content-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h3><i class="fas fa-money-bill-wave me-2"></i>Payments</h3>
                            <button class="btn btn-primary" onclick="showAddPaymentModal()">
                                <i class="fas fa-plus me-2"></i>Record Payment
                            </button>
                        </div>
                        
                        <div class="table-container">
                            <table class="table table-hover" id="paymentsTable">
                                <thead>
                                    <tr>
                                        <th>Receipt #</th>
                                        <th>Taxpayer</th>
                                        <th>Amount</th>
                                        <th>Category</th>
                                        <th>Method</th>
                                        <th>Date</th>
                                        <th>Approval</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="paymentsList">
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Wallet Top-Ups Section -->
                    <div id="wallet-topups" class="content-card">
                        <h3 class="mb-4"><i class="fas fa-wallet me-2"></i>Wallet Top-Ups</h3>

                        <div class="table-container">
                            <table class="table table-hover" id="walletTopupsTable">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Taxpayer</th>
                                        <th>Amount</th>
                                        <th>Channel</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody id="walletTopupsList">
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Manage Staff Section -->
                    <?php if (in_array($role, ['admin', 'super_admin'], true)): ?>
                    <div id="staff" class="content-card">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h3><i class="fas fa-user-tie me-2"></i>Manage Staff</h3>
                            <button class="btn btn-primary" onclick="showAddStaffModal()">
                                <i class="fas fa-plus me-2"></i>Add Staff
                            </button>
                        </div>

                        <div class="table-container">
                            <table class="table table-hover" id="staffTable">
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th>Full Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Department</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="staffList">
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Reports Section -->
                    <div id="reports" class="content-card">
                        <h3 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Reports</h3>
                        
                        <div class="row mb-4">
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <h5 class="card-title">Total Revenue</h5>
                                        <h2 class="text-primary" id="reportRevenue">₵0</h2>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <h5 class="card-title">Total Payments</h5>
                                        <h2 class="text-success" id="reportPayments">0</h2>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-body text-center">
                                        <h5 class="card-title">Active Taxpayers</h5>
                                        <h2 class="text-info" id="reportTaxpayers">0</h2>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0">Generate Report</h5>
                                    </div>
                                    <div class="card-body">
                                        <form id="reportForm">
                                            <div class="mb-3">
                                                <label class="form-label">Report Type</label>
                                                <select class="form-control" id="reportType">
                                                    <option value="daily">Daily Report</option>
                                                    <option value="weekly">Weekly Report</option>
                                                    <option value="monthly">Monthly Report</option>
                                                    <option value="yearly">Yearly Report</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Start Date</label>
                                                <input type="date" class="form-control" id="startDate">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">End Date</label>
                                                <input type="date" class="form-control" id="endDate">
                                            </div>
                                            <button type="button" class="btn btn-success" onclick="generateReport()">
                                                <i class="fas fa-file-pdf me-2"></i>Generate PDF Report
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Audit Logs Section (Admin only) -->
                    <?php if ($role == 'admin'): ?>
                    <div id="audit" class="content-card">
                        <h3 class="mb-4"><i class="fas fa-history me-2"></i>Audit Logs</h3>
                        
                        <div class="table-container">
                            <table class="table table-hover" id="auditTable">
                                <thead>
                                    <tr>
                                        <th>Timestamp</th>
                                        <th>User</th>
                                        <th>Action</th>
                                        <th>Details</th>
                                        <th>IP Address</th>
                                    </tr>
                                </thead>
                                <tbody id="auditLogsList">
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modals (same as before) -->
    <div class="modal fade" id="addTaxpayerModal" tabindex="-1">
        <!-- Same modal content as before -->
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Taxpayer</h5>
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
                        <span class="btn-text">Add Taxpayer</span>
                        <span class="btn-spinner spinner-border spinner-border-sm d-none" role="status"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="addCategoryModal" tabindex="-1">
        <!-- Same modal content as before -->
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Tax Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="categoryForm">
                        <div class="mb-3">
                            <label class="form-label">Category Name *</label>
                            <input type="text" class="form-control" id="categoryName" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Amount (₵) *</label>
                            <input type="number" step="0.01" class="form-control" id="categoryAmount" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Frequency</label>
                            <select class="form-control" id="categoryFrequency">
                                <option value="daily">Daily</option>
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly</option>
                                <option value="one-time">One Time</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" id="categoryDescription" rows="2"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="submitCategoryBtn" onclick="addCategory()">
                        <span class="btn-text">Add Category</span>
                        <span class="btn-spinner spinner-border spinner-border-sm d-none" role="status"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Staff Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="staffForm">
                        <div class="mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="staffFullName" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Username *</label>
                                <input type="text" class="form-control" id="staffUsername" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Email *</label>
                                <input type="email" class="form-control" id="staffEmail" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password *</label>
                            <input type="password" class="form-control" id="staffPassword" minlength="6" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Role *</label>
                                <select class="form-control" id="staffRole">
                                    <option value="revenue_officer">Revenue Officer</option>
                                    <option value="auditor">Auditor</option>
                                    <option value="viewer">Viewer</option>
                                    <?php if ($role === 'super_admin'): ?>
                                    <option value="admin">Admin</option>
                                    <option value="super_admin">Super Admin</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Department</label>
                                <input type="text" class="form-control" id="staffDepartment">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" id="staffPhone">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="submitStaffBtn" onclick="addStaff()">
                        <span class="btn-text">Add Staff</span>
                        <span class="btn-spinner spinner-border spinner-border-sm d-none" role="status"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="addPaymentModal" tabindex="-1">
        <!-- Same modal content as before -->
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
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    
    <script>
        const currentUserRole = <?= json_encode($role) ?>;
        const currentUserId = <?= json_encode($user_id) ?>;

        // Show section
        function showSection(sectionId) {
            $('.content-card').removeClass('active');
            $('#' + sectionId).addClass('active');
            
            $('.sidebar-btn').removeClass('active');
            $(`.sidebar-btn[onclick*="${sectionId}"]`).addClass('active');
            
            // Load data based on section
            if (sectionId === 'dashboard') loadDashboard();
            else if (sectionId === 'taxpayers') loadTaxpayers();
            else if (sectionId === 'categories') loadCategories();
            else if (sectionId === 'payments') loadPayments();
            else if (sectionId === 'wallet-topups') loadWalletTopups();
            else if (sectionId === 'staff') loadStaff();
            else if (sectionId === 'reports') loadReports();
            else if (sectionId === 'audit') loadAuditLogs();
        }
        
        // Load Dashboard
        function loadDashboard() {
            $.get('?action=get_dashboard_stats', function(data) {
                $('#totalTaxpayers').text(data.total_taxpayers);
                $('#totalCategories').text(data.total_categories);
                $('#totalPayments').text(data.total_payments);
                $('#totalRevenue').text('₵' + parseFloat(data.total_revenue || 0).toFixed(2));
                
                let html = '';
                data.recent_payments.forEach(p => {
                    html += `<tr>
                        <td><span class="badge-receipt">${p.receipt_number}</span></td>
                        <td>${p.taxpayer_name}</td>
                        <td>₵${parseFloat(p.amount).toFixed(2)}</td>
                        <td>${p.category_name}</td>
                    </tr>`;
                });
                $('#recentPayments').html(html);
            });
        }
        
        // Load Taxpayers
        function loadTaxpayers() {
            $.get('?action=get_taxpayers', function(data) {
                let html = '';
                data.forEach(t => {
                    let statusBadge = '';
                    if (t.status === 'active') {
                        statusBadge = '<span class="badge bg-success">Active</span>';
                    } else if (t.status === 'suspended') {
                        statusBadge = '<span class="badge bg-danger">Suspended</span>';
                    } else if (t.status === 'inactive') {
                        statusBadge = '<span class="badge bg-secondary">Inactive</span>';
                    } else {
                        statusBadge = '<span class="badge bg-warning text-dark">Pending</span>';
                    }

                    let verifyBtn = '';
                    if (t.status === 'pending' && (currentUserRole === 'admin' || currentUserRole === 'super_admin')) {
                        verifyBtn = `
                            <button class="btn btn-sm btn-outline-success" onclick="verifyTaxpayer(${t.id})" title="Verify & Activate">
                                <i class="fas fa-check"></i> Verify
                            </button>`;
                    }

                    html += `<tr>
                        <td>${t.id}</td>
                        <td>${t.name}</td>
                        <td>${t.business_name || '-'}</td>
                        <td>${t.phone}</td>
                        <td>${t.email || '-'}</td>
                        <td>${new Date(t.registration_date).toLocaleDateString()}</td>
                        <td>${statusBadge}</td>
                        <td>
                            ${verifyBtn}
                            <button class="btn btn-sm btn-danger" onclick="deleteTaxpayer(${t.id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>`;
                });
                $('#taxpayersList').html(html);
                
                // Initialize DataTable if not already
                if (!$.fn.DataTable.isDataTable('#taxpayersTable')) {
                    $('#taxpayersTable').DataTable({
                        pageLength: 10,
                        searching: true,
                        ordering: true
                    });
                }
            });
        }
        
        // Load Categories
        function loadCategories() {
            $.get('?action=get_categories', function(data) {
                let html = '';
                data.forEach(c => {
                    html += `<tr>
                        <td>${c.id}</td>
                        <td>${c.category_name}</td>
                        <td>₵${parseFloat(c.amount).toFixed(2)}</td>
                        <td>${c.frequency}</td>
                        <td>${c.description || '-'}</td>
                        <td>
                            <button class="btn btn-sm btn-danger" onclick="deleteCategory(${c.id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>`;
                });
                $('#categoriesList').html(html);
            });
        }
        
        // Load Payments
        function loadPayments() {
            $.get('?action=get_payments', function(data) {
                let html = '';
                data.forEach(p => {
                    let approvalBadge = '';
                    if (p.approval_status === 'approved') {
                        approvalBadge = '<span class="badge bg-success">Approved</span>';
                    } else if (p.approval_status === 'rejected') {
                        approvalBadge = '<span class="badge bg-danger">Rejected</span>';
                    } else {
                        approvalBadge = '<span class="badge bg-warning text-dark">Pending</span>';
                    }

                    let approvalActions = '';
                    if (p.approval_status === 'pending' && (currentUserRole === 'admin' || currentUserRole === 'super_admin')) {
                        approvalActions = `
                            <button class="btn btn-sm btn-outline-success" onclick="decidePayment(${p.id}, 'approved')" title="Approve">
                                <i class="fas fa-check"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger" onclick="decidePayment(${p.id}, 'rejected')" title="Reject">
                                <i class="fas fa-times"></i>
                            </button>`;
                    }

                    html += `<tr>
                        <td><span class="badge-receipt">${p.receipt_number}</span></td>
                        <td>${p.taxpayer_name}</td>
                        <td>₵${parseFloat(p.amount).toFixed(2)}</td>
                        <td>${p.category_name}</td>
                        <td><span class="badge bg-info">${p.payment_method}</span></td>
                        <td>${new Date(p.payment_date).toLocaleString()}</td>
                        <td>${approvalBadge}</td>
                        <td>
                            <button class="btn btn-sm btn-success" onclick="printReceipt('${p.receipt_number}')">
                                <i class="fas fa-print"></i>
                            </button>
                            ${approvalActions}
                        </td>
                    </tr>`;
                });
                $('#paymentsList').html(html);
            });
        }

        // Load Wallet Top-Ups
        function loadWalletTopups() {
            $.get('?action=get_wallet_topups', function(data) {
                let html = '';
                data.forEach(w => {
                    const statusClass = w.status === 'completed' ? 'bg-success' : (w.status === 'failed' ? 'bg-danger' : 'bg-warning text-dark');
                    html += `<tr>
                        <td class="small">${w.reference}</td>
                        <td>${w.taxpayer_name} <span class="text-muted small">(${w.taxpayer_number})</span></td>
                        <td>GHS ${parseFloat(w.amount).toFixed(2)}</td>
                        <td class="text-capitalize">${w.channel || '—'}</td>
                        <td><span class="badge ${statusClass}">${w.status}</span></td>
                        <td>${new Date(w.created_at).toLocaleString()}</td>
                    </tr>`;
                });
                $('#walletTopupsList').html(html || '<tr><td colspan="6" class="text-center text-muted">No wallet top-ups yet.</td></tr>');
            });
        }

        // Load Staff
        function loadStaff() {
            $.get('?action=get_users', function(data) {
                let html = '';
                data.forEach(u => {
                    const statusBadge = u.is_active == 1
                        ? '<span class="badge bg-success">Active</span>'
                        : '<span class="badge bg-secondary">Inactive</span>';
                    const isSelf = String(u.id) === String(currentUserId);

                    html += `<tr>
                        <td>${u.username}</td>
                        <td>${u.full_name}</td>
                        <td>${u.email}</td>
                        <td class="text-capitalize">${u.role.replace('_',' ')}</td>
                        <td>${u.department || '-'}</td>
                        <td>${statusBadge}</td>
                        <td>
                            ${isSelf ? '<span class="text-muted small">(you)</span>' : `
                                <button class="btn btn-sm btn-outline-secondary" onclick="toggleStaffStatus(${u.id})" title="Activate/Deactivate">
                                    <i class="fas fa-power-off"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-danger" onclick="deleteStaff(${u.id})" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            `}
                        </td>
                    </tr>`;
                });
                $('#staffList').html(html || '<tr><td colspan="7" class="text-center text-muted">No staff accounts found.</td></tr>');
            });
        }

        function showAddStaffModal() {
            $('#staffForm')[0].reset();
            new bootstrap.Modal(document.getElementById('addStaffModal')).show();
        }

        function addStaff() {
            const fullName = $('#staffFullName').val().trim();
            const username = $('#staffUsername').val().trim();
            const email = $('#staffEmail').val().trim();
            const password = $('#staffPassword').val();

            if (!fullName || !username || !email || password.length < 6) {
                showAlert('Please fill in all required fields (password must be at least 6 characters).', 'danger');
                return;
            }

            let data = {
                add_user: true,
                full_name: fullName,
                username: username,
                email: email,
                password: password,
                new_role: $('#staffRole').val(),
                department: $('#staffDepartment').val(),
                phone: $('#staffPhone').val()
            };

            const $btn = $('#submitStaffBtn');
            setButtonLoading($btn, true);

            $.post('', data, function(response) {
                if (response.success) {
                    bootstrap.Modal.getInstance(document.getElementById('addStaffModal')).hide();
                    loadStaff();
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

        function toggleStaffStatus(userId) {
            if (!confirm('Toggle this staff account\'s active status?')) return;

            $.post('', { toggle_user_active: true, target_id: userId }, function(response) {
                if (response.success) {
                    loadStaff();
                    showAlert(response.message, 'success');
                } else {
                    showAlert(response.message, 'danger');
                }
            }, 'json')
            .fail(function() {
                showAlert('Could not reach the server. Please try again.', 'danger');
            });
        }

        function deleteStaff(userId) {
            if (!confirm('Are you sure you want to permanently delete this staff account?')) return;

            $.post('', { delete_user: true, target_id: userId }, function(response) {
                if (response.success) {
                    loadStaff();
                    showAlert(response.message, 'success');
                } else {
                    showAlert(response.message, 'danger');
                }
            }, 'json')
            .fail(function() {
                showAlert('Could not reach the server. Please try again.', 'danger');
            });
        }

        // Verify and activate a pending taxpayer (admin/super_admin only)
        function verifyTaxpayer(taxpayerId) {
            if (!confirm('Verify this taxpayer and set their status to Active?')) return;

            $.post('', { verify_taxpayer: true, taxpayer_id: taxpayerId }, function(response) {
                if (response.success) {
                    loadTaxpayers();
                    showAlert(response.message, 'success');
                } else {
                    showAlert(response.message, 'danger');
                }
            }, 'json')
            .fail(function() {
                showAlert('Could not reach the server. Please try again.', 'danger');
            });
        }

        // Approve or reject a pending payment (admin/super_admin only)
        function decidePayment(paymentId, decision) {
            const label = decision === 'approved' ? 'approve' : 'reject';
            if (!confirm(`Are you sure you want to ${label} this payment?`)) return;

            $.post('', { set_payment_approval: true, payment_id: paymentId, decision: decision }, function(response) {
                if (response.success) {
                    loadPayments();
                    showAlert(response.message, 'success');
                } else {
                    showAlert(response.message, 'danger');
                }
            }, 'json')
            .fail(function() {
                showAlert('Could not reach the server. Please try again.', 'danger');
            });
        }
        
        // Load Reports
        function loadReports() {
            $.get('?action=get_dashboard_stats', function(data) {
                $('#reportRevenue').text('₵' + parseFloat(data.total_revenue || 0).toFixed(2));
                $('#reportPayments').text(data.total_payments);
                $('#reportTaxpayers').text(data.total_taxpayers);
                
                // Set default dates
                let today = new Date().toISOString().split('T')[0];
                let firstDay = new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().split('T')[0];
                $('#startDate').val(firstDay);
                $('#endDate').val(today);
            });
        }
        
        // Load Audit Logs
        function loadAuditLogs() {
            $.get('?action=get_audit_logs', function(data) {
                let html = '';
                data.forEach(log => {
                    html += `<tr>
                        <td>${new Date(log.created_at).toLocaleString()}</td>
                        <td>${log.full_name || 'Demo User'}</td>
                        <td>${log.action}</td>
                        <td>${log.details || '-'}</td>
                        <td>${log.ip_address || '-'}</td>
                    </tr>`;
                });
                $('#auditLogsList').html(html);
            });
        }
        
        // Show Add Taxpayer Modal
        function showAddTaxpayerModal() {
            $('#taxpayerForm')[0].reset();
            new bootstrap.Modal(document.getElementById('addTaxpayerModal')).show();
        }
        
        // Add Taxpayer
        function addTaxpayer() {
            // Client-side validation (button is type="button", so native
            // HTML5 required validation never runs without this check)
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

            $.post('', data, function(response) {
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
        
        // Show Add Category Modal
        function showAddCategoryModal() {
            $('#categoryForm')[0].reset();
            new bootstrap.Modal(document.getElementById('addCategoryModal')).show();
        }
        
        // Add Category
        function addCategory() {
            const name = $('#categoryName').val().trim();
            const amount = $('#categoryAmount').val();

            if (!name || amount === '' || isNaN(amount)) {
                showAlert('Please fill in all required fields (Category Name, Amount).', 'danger');
                return;
            }

            let data = {
                add_category: true,
                name: name,
                amount: amount,
                description: $('#categoryDescription').val(),
                frequency: $('#categoryFrequency').val()
            };

            const $btn = $('#submitCategoryBtn');
            setButtonLoading($btn, true);

            $.post('', data, function(response) {
                if (response.success) {
                    bootstrap.Modal.getInstance(document.getElementById('addCategoryModal')).hide();
                    loadCategories();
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
        
        // Show Add Payment Modal
        function showAddPaymentModal() {
            // Load taxpayers and categories for dropdowns
            $.get('?action=get_taxpayers', function(taxpayers) {
                let options = '<option value="">Select Taxpayer</option>';
                taxpayers.forEach(t => {
                    options += `<option value="${t.id}">${t.name}</option>`;
                });
                $('#paymentTaxpayer').html(options);
            });
            
            $.get('?action=get_categories', function(categories) {
                let options = '<option value="">Select Category</option>';
                categories.forEach(c => {
                    options += `<option value="${c.id}" data-amount="${c.amount}">${c.category_name} (₵${c.amount})</option>`;
                });
                $('#paymentCategory').html(options);
            });
            
            $('#paymentForm')[0].reset();
            new bootstrap.Modal(document.getElementById('addPaymentModal')).show();
        }
        
        // Update amount when category changes
        $('#paymentCategory').on('change', function() {
            let amount = $(this).find(':selected').data('amount');
            if (amount) {
                $('#paymentAmount').val(amount);
            }
        });
        
        // Add Payment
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

            $.post('', data, function(response) {
                if (response.success) {
                    bootstrap.Modal.getInstance(document.getElementById('addPaymentModal')).hide();
                    loadPayments();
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
        
        // Delete Taxpayer
        function deleteTaxpayer(id) {
            if (confirm('Are you sure you want to delete this taxpayer?')) {
                $.post('', { delete_taxpayer: true, id: id }, function(response) {
                    if (response.success) {
                        loadTaxpayers();
                        showAlert(response.message, 'success');
                    } else {
                        showAlert(response.message, 'danger');
                    }
                }, 'json');
            }
        }
        
        // Delete Category
        function deleteCategory(id) {
            if (confirm('Are you sure you want to delete this category?')) {
                $.post('', { delete_category: true, id: id }, function(response) {
                    if (response.success) {
                        loadCategories();
                        showAlert(response.message, 'success');
                    } else {
                        showAlert(response.message, 'danger');
                    }
                }, 'json')
                .fail(function() {
                    showAlert('Could not reach the server. Please try again.', 'danger');
                });
            }
        }
        
        // Generate Report
        function generateReport() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();
            
            doc.setFontSize(20);
            doc.text('District Assembly Tax Report', 20, 20);
            
            doc.setFontSize(12);
            doc.text(`Report Type: ${$('#reportType').val()}`, 20, 30);
            doc.text(`Period: ${$('#startDate').val()} to ${$('#endDate').val()}`, 20, 37);
            doc.text(`Generated: ${new Date().toLocaleString()}`, 20, 44);
            
            // Add summary
            doc.setFontSize(16);
            doc.text('Summary', 20, 60);
            
            doc.setFontSize(12);
            doc.text(`Total Revenue: ${$('#reportRevenue').text()}`, 20, 70);
            doc.text(`Total Payments: ${$('#reportPayments').text()}`, 20, 77);
            doc.text(`Active Taxpayers: ${$('#reportTaxpayers').text()}`, 20, 84);
            
            doc.save('tax_report.pdf');
        }
        
        // Print Receipt
        function printReceipt(receiptNumber) {
            window.open(`receipt.php?receipt=${receiptNumber}`, '_blank');
        }
        
        // Toggle a submit button's loading state (disables it + shows spinner
        // while a request is in flight, and always restores it afterward so
        // it never gets stuck disabled)
        function setButtonLoading($btn, isLoading) {
            $btn.prop('disabled', isLoading);
            $btn.find('.btn-text').toggleClass('d-none', isLoading);
            $btn.find('.btn-spinner').toggleClass('d-none', !isLoading);
        }

        // Show Alert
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
        
        // Initialize
        $(document).ready(function() {
            loadDashboard();
        });
    </script>
</body>
</html>