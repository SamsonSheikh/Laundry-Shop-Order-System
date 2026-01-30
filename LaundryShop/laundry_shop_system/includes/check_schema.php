<?php
require_once __DIR__ . '/includes/db_connect.php';

echo "=== CUSTOMERS TABLE COLUMNS ===\n";
$cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
foreach ($cols as $col) {
    echo $col . "\n";
}

echo "\n=== SAMPLE CUSTOMERS ===\n";
$stmt = $pdo->query("SELECT * FROM customers LIMIT 3");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    print_r($row);
}

echo "\n=== ORDERS TABLE COLUMNS ===\n";
$cols = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN, 0);
foreach ($cols as $col) {
    echo $col . "\n";
}
?>
