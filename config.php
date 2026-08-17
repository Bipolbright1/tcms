<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'tsxyngwx_tax_management_system');
define('DB_PASS', 'cmPcZHadY6KHXPrCDPUM');
define('DB_NAME', 'tsxyngwx_tax_management_system');
// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset
$conn->set_charset("utf8mb4");

// Auto-create audit_logs table if it doesn't exist
$conn->query("
    CREATE TABLE IF NOT EXISTS audit_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        action_type VARCHAR(50) NOT NULL,
        module VARCHAR(50) DEFAULT 'GENERAL',
        description TEXT,
        ip_address VARCHAR(45),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

// Start session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Function to sanitize input
function sanitize($data) {
    global $conn;
    return mysqli_real_escape_string($conn, htmlspecialchars(trim($data)));
}

// Function to generate receipt number
function generateReceiptNumber() {
    return 'RCP-' . date('Ymd') . '-' . strtoupper(uniqid());
}

// Function to log audit
function logAudit($user_id, $action, $details = '', $module = 'PAYMENTS') {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $action_type = 'CREATE';
    $description = $details ? "$action: $details" : $action;

    $stmt = $conn->prepare("INSERT INTO audit_logs (user_id, action_type, module, description, ip_address) VALUES (?, ?, ?, ?, ?)");

    // Guard: if prepare() fails, log the error and return gracefully
    if ($stmt === false) {
        error_log("logAudit prepare failed: " . $conn->error);
        return false;
    }

    $stmt->bind_param("issss", $user_id, $action_type, $module, $description, $ip);
    $stmt->execute();
    $stmt->close();
}

// Function to redirect
function redirect($url) {
    header("Location: $url");
    exit();
}
?>
