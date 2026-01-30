<?php
require_once __DIR__ . '/includes/db_connect.php';

echo "=== ORDERS TABLE COLUMNS ===\n";
$cols = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN, 0);
foreach ($cols as $col) {
    echo $col . "\n";
}

echo "\n=== SAMPLE ORDER WITH JOIN ===\n";
$stmt = $pdo->query("SELECT o.*, c.phone_number, c.full_name FROM orders o LEFT JOIN customers c ON o.customer_id = c.customer_id LIMIT 1");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
print_r($row);
?>
