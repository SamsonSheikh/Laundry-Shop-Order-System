<?php
require_once './includes/db_connect.php';

try {
    // Check table structure
    $stmt = $pdo->query("DESCRIBE services");
    echo "<h3>Services Table Structure:</h3>";
    echo "<pre>";
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
    echo "</pre>";

    // Check table data
    $stmt = $pdo->query("SELECT * FROM services");
    echo "<h3>Services Table Data:</h3>";
    echo "<pre>";
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
    echo "</pre>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>