<?php
require_once __DIR__ . '/includes/db_connect.php';

$searchContact = '09161618436'; // Test with the customer's phone number

echo "Searching for contact: " . $searchContact . "\n\n";

// Detect which contact column exists in customers table
$cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
echo "Available columns: " . implode(', ', $cols) . "\n\n";

$phoneCols = ['phone_number', 'contact', 'contact_number', 'phone'];
$phoneCol = null;
foreach ($phoneCols as $c) {
    if (in_array($c, $cols, true)) { 
        echo "Found column: $c\n";
        $phoneCol = $c; 
        break; 
    }
}

if ($phoneCol) {
    echo "Using column: $phoneCol\n\n";
    
    // Search for customer
    $stmt = $pdo->prepare("SELECT customer_id, full_name, phone_number FROM customers WHERE " . $phoneCol . " = ? LIMIT 1");
    $stmt->execute([$searchContact]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($customer) {
        echo "Customer found:\n";
        print_r($customer);
        
        // Get their orders
        echo "\nSearching for orders for customer_id: " . $customer['customer_id'] . "\n";
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE customer_id = ? ORDER BY order_id DESC LIMIT 1");
        $stmt->execute([$customer['customer_id']]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            echo "Order found:\n";
            print_r($order);
        } else {
            echo "No orders found for this customer.\n";
        }
    } else {
        echo "Customer not found!\n";
    }
} else {
    echo "No phone column found!\n";
}
?>
