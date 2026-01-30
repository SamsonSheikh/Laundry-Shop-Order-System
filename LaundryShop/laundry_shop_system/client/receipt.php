<?php
require_once __DIR__ . '/../includes/db_connect.php';

$order_id = !empty($_GET['order_id']) ? intval($_GET['order_id']) : 0;
if (!$order_id) { echo 'Order ID required.'; exit; }
try {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = ? LIMIT 1");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) { echo 'Order not found.'; exit; }
    $stmt = $pdo->prepare("SELECT od.*, s.service_name FROM order_details od LEFT JOIN services s ON od.service_id = s.service_id WHERE od.order_id = ?");
    $stmt->execute([$order_id]);
    $details = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT iu.*, i.item_name, i.unit, i.price_per_unit FROM inventory_usage iu LEFT JOIN inventory i ON iu.item_id = i.item_id WHERE iu.order_id = ?");
    $stmt->execute([$order_id]);
    $extras = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { echo 'DB error: ' . $e->getMessage(); exit; }
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>Receipt #<?= $order_id ?></title>
<style>body{font-family:Arial;margin:0;padding:0}</style>
</head><body>
<?php include __DIR__ . '/header.php'; ?>
<div style="max-width:900px;margin:20px auto;padding:12px;background:#fff;border-radius:6px;">
<h2>Receipt — Order #<?= $order_id ?></h2>
<p><strong>Name:</strong> <?= htmlspecialchars($order['full_name']) ?> | <strong>Contact:</strong> <?= htmlspecialchars($order['contact']) ?></p>
<p><strong>Date:</strong> <?= htmlspecialchars($order['order_date'] ?? '') ?></p>
<h3>Items</h3>
<table>
<tr><th>Service</th><th>Weight</th><th>Subtotal (₱)</th></tr>
<?php foreach ($details as $d): ?>
    <tr><td><?= htmlspecialchars($d['service_name'] ?? '') ?></td><td><?= htmlspecialchars($d['weight_kg'] ?? '') ?></td><td>₱<?= number_format($d['subtotal'] ?? 0,2) ?></td></tr>
<?php endforeach; ?>
</table>
<?php if ($extras): ?>
<h3>Extras</h3>
<table>
<tr><th>Item</th><th>Qty</th><th>Unit</th><th>Price/Unit</th></tr>
<?php foreach ($extras as $ex): ?>
    <tr><td><?= htmlspecialchars($ex['item_name'] ?? '') ?></td><td><?= htmlspecialchars($ex['quantity_used']) ?></td><td><?= htmlspecialchars($ex['unit'] ?? '') ?></td><td><?= isset($ex['price_per_unit'])? '₱'.number_format($ex['price_per_unit'],2):'-' ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<h3>Total: ₱<?= number_format($order['total_amount'],2) ?></h3>
<p><button onclick="window.print();">Print / Save as PDF</button></p>
</body></html>
