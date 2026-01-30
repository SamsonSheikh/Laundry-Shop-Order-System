<?php
// Database connection for Laundry Shop Order System

require_once __DIR__ . '/error_handler.php'; 

$host = 'localhost';        
$db   = 'laundry';  
$user = 'root';             
$pass = '';                 
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    logError("Database connection failed: " . $e->getMessage());
    die("Database connection failed. Please contact support.");
}
?>
