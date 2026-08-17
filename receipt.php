<?php
require_once 'config.php';

if (!isset($_GET['receipt'])) {
    die('No receipt number provided');
}

$receipt = sanitize($_GET['receipt']);

$stmt = $conn->prepare("
    SELECT p.*, t.name as taxpayer_name, t.business_name, t.phone, t.address_line1 as address,
           c.category_name, c.amount as category_amount, u.full_name as recorded_by_name
    FROM payments p
    JOIN taxpayers t ON p.taxpayer_id = t.id
    JOIN tax_categories c ON p.category_id = c.id
    LEFT JOIN users u ON p.recorded_by = u.id
    WHERE p.receipt_number = ?
");
$stmt->bind_param("s", $receipt);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

if (!$row) {
    die('Receipt not found');
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Receipt</title>
    <style>
        body { font-family: monospace; padding: 20px; }
        .receipt { max-width: 400px; margin: auto; border: 2px dashed #000; padding: 20px; }
        .header { text-align: center; border-bottom: 1px solid #000; padding-bottom: 10px; }
        .details { margin: 20px 0; }
        .row { display: flex; justify-content: space-between; margin: 5px 0; }
        .total { border-top: 2px solid #000; margin-top: 10px; padding-top: 10px; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="receipt">
        <div class="header">
            <h3>DISTRICT ASSEMBLY</h3>
            <p>OFFICIAL TAX RECEIPT</p>
        </div>
        
        <div class="details">
            <div class="row">
                <span>Receipt No:</span>
                <span><?php echo $row['receipt_number']; ?></span>
            </div>
            <div class="row">
                <span>Date:</span>
                <span><?php echo date('d/m/Y H:i', strtotime($row['payment_date'])); ?></span>
            </div>
            <div class="row">
                <span>Taxpayer:</span>
                <span><?php echo $row['taxpayer_name']; ?></span>
            </div>
            <div class="row">
                <span>Business:</span>
                <span><?php echo $row['business_name'] ?: '-'; ?></span>
            </div>
            <div class="row">
                <span>Category:</span>
                <span><?php echo $row['category_name']; ?></span>
            </div>
            <div class="row">
                <span>Payment Method:</span>
                <span><?php echo $row['payment_method']; ?></span>
            </div>
            <div class="row total">
                <span>Amount Paid:</span>
                <span>₵<?php echo number_format($row['amount'], 2); ?></span>
            </div>
        </div>
        
        <div class="text-center mt-3">
            <p>Thank you for your payment!</p>
            <p class="no-print">
                <button onclick="window.print()">Print Receipt</button>
                <button onclick="window.close()">Close</button>
            </p>
        </div>
    </div>
</body>
</html>