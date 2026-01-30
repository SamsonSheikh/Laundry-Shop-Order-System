<?php
require_once '../includes/db_connect.php';

try {
    // Create admins table if it doesn't exist
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        admin_id INT PRIMARY KEY AUTO_INCREMENT,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(64) NOT NULL
    )");
    
    // Check if there are any admin users
    $stmt = $pdo->query("SELECT COUNT(*) FROM admins");
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        // Create a default admin user (username: admin, password: admin123)
        $username = 'admin';
        $password = hash('sha256', 'admin123');
        $stmt = $pdo->prepare("INSERT INTO admins (username, password) VALUES (?, ?)");
        $stmt->execute([$username, $password]);
        echo "Default admin account created:<br>";
        echo "Username: admin<br>";
        echo "Password: admin123<br>";
    } else {
        echo "Admin accounts already exist.";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>