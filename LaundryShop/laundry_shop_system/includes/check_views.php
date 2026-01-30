<?php
require_once './includes/db_connect.php';

try {
    // Check for any views
    $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'");
    echo "<h3>Database Views:</h3>";
    echo "<pre>";
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
    echo "</pre>";

    // Show create view statements if any exist
    $views = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    foreach ($views as $view) {
        $stmt = $pdo->query("SHOW CREATE VIEW " . $view);
        echo "<h4>View: $view</h4>";
        echo "<pre>";
        print_r($stmt->fetch(PDO::FETCH_ASSOC));
        echo "</pre>";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>