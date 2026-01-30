<?php
require_once __DIR__ . '/includes/db_connect.php';

try {
    // Add status column
    $pdo->exec('ALTER TABLE customers ADD COLUMN status VARCHAR(20) DEFAULT "Account"');
    echo "Status column added successfully\n";

    // Update guest accounts (those with GUEST_ password hash) to have Guest status
    $stmt = $pdo->prepare('UPDATE customers SET status = "Guest" WHERE password_hash LIKE "GUEST_%"');
    $stmt->execute();
    echo "Guest accounts updated\n";

    // Verify the changes
    echo "\n=== UPDATED CUSTOMERS TABLE ===\n";
    $stmt = $pdo->query("SELECT customer_id, full_name, phone_number, status, password_hash FROM customers LIMIT 5");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        print_r($row);
        echo "\n";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>