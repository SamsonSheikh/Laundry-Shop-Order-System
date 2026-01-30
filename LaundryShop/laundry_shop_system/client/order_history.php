<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

if (!isset($_SESSION['customer_id'])) {
    header('Location: ../index.php'); exit();
}
$customer_id = intval($_SESSION['customer_id']);

// fetch orders for this customer by matching contact or customer_id if orders track it
$stmt = $pdo->prepare("SELECT o.order_id, o.order_date, o.total_amount, o.status_id, o.total_weight,
    (SELECT GROUP_CONCAT(CONCAT(s.service_name, ' x', od.quantity) SEPARATOR ', ') FROM order_details od JOIN services s ON od.service_id = s.service_id WHERE od.order_id = o.order_id) AS services
    FROM orders o WHERE o.customer_id = ? ORDER BY o.order_id DESC");
try {
    $stmt->execute([$customer_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $orders = [];
}
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>My Orders</title></head><body>
<?php include __DIR__ . '/header.php'; ?>
<div style="max-width:900px;margin:20px auto;padding:12px;background:#fff;border-radius:6px;">
<h2>My Orders</h2>
<p>Welcome, <?= htmlspecialchars($_SESSION['customer_name'] ?? '') ?> — <a href="order_portal.php">Create order</a> | <a href="logout.php">Logout</a></p>
<table border="1" cellpadding="6" style="width:100%;border-collapse:collapse">
<tr><th>ID</th><th>Date</th><th>Services</th><th>Weight</th><th>Amount</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($orders as $o): ?>
    <tr>
        <td><?= $o['order_id'] ?></td>
        <td><?= $o['order_date'] ?></td>
        <td><?= htmlspecialchars($o['services'] ?? '-') ?></td>
        <td><?= $o['total_weight'] ?></td>
        <td><?= $o['total_amount'] ?></td>
        <td><?= $o['status_id'] ?></td>
        <td><a href="order_landing.php?order_id=<?= $o['order_id'] ?>">View</a> | <a href="receipt.php?order_id=<?= $o['order_id'] ?>">Receipt</a></td>
    </tr>
<?php endforeach; ?>
</table>
</div>
</body></html>
