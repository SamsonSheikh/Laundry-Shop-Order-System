<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

$message = '';
// ensure password_hash column exists on customers table
try {
    $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN,0);
    if (!in_array('password_hash', $cols, true)) {
        $pdo->exec("ALTER TABLE customers ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL");
    }
} catch (Exception $e) {
    // ignore - site will still work but signup may fail
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($name === '' || $contact === '' || $password === '') {
        $message = 'Please fill all fields.';
    } else {
        try {
            // detect phone/contact column in customers table (support multiple schema variants)
            $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
            $phoneCandidates = ['phone_number', 'contact', 'contact_number', 'phone'];
            $phoneCol = null;
            foreach ($phoneCandidates as $c) {
                if (in_array($c, $cols, true)) { $phoneCol = $c; break; }
            }
            if (!$phoneCol) { $phoneCol = 'phone_number'; }

            // check existing by detected contact column
            $stmt = $pdo->prepare("SELECT customer_id FROM customers WHERE " . $phoneCol . " = ? LIMIT 1");
            $stmt->execute([$contact]);
            if ($stmt->fetch()) {
                $message = 'An account with that contact already exists. Please login.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare("INSERT INTO customers (full_name, " . $phoneCol . ", password_hash) VALUES (?, ?, ?)");
                $ins->execute([$name, $contact, $hash]);
                $customer_id = $pdo->lastInsertId();
                $_SESSION['customer_id'] = $customer_id;
                $_SESSION['customer_name'] = $name;
                header('Location: order_portal.php');
                exit();
            }
        } catch (Exception $e) {
            $message = 'Signup failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Sign up</title>
    <style>
        body{font-family:Arial,Helvetica,sans-serif;background:#f3f6fb;margin:0;padding:0}
        .container{max-width:600px;margin:40px auto;background:#fff;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,.06);padding:30px}
        h2{text-align:center;color:#007BFF;margin-top:0;margin-bottom:25px;font-size:28px}
        form label{display:block;margin-top:15px;font-weight:bold;color:#333;margin-bottom:5px}
        form input{width:98%;padding:12px;border:1px solid #ddd;border-radius:6px;margin-top:0;font-size:16px}
        form input:focus{border-color:#007BFF;outline:none}
        button{padding:12px 30px;background:#007BFF;color:#fff;border:none;border-radius:6px;cursor:pointer;font-size:16px;margin-top:20px;width:100%}
        button:hover{background:#0056b3}
        .message{color:#721c24;background:#f8d7da;border:1px solid #f5c6cb;border-radius:6px;padding:12px;margin-bottom:20px;font-weight:500}
        .links{margin-top:25px;text-align:center;color:#666;border-top:1px solid #eee;padding-top:20px}
        .links a{color:#007BFF;text-decoration:none;margin:0 15px;font-weight:500}
        .links a:hover{text-decoration:underline}
        .guest-link{color:#28a745!important;font-weight:600}
    </style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="container">
    <h2>Sign up</h2>
    <?php if ($message): ?><div class="message"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <form method="post">
        <label>Full name</label>
        <input name="full_name" required>
        <label>Contact (phone)</label>
        <input name="contact" required>
        <label>Password</label>
        <input name="password" type="password" required>
        <button type="submit">Create account</button>
    </form>
    <div class="links">
        Already have an account? <a href="../index.php">Login</a> | <a href="order_portal.php?guest=1" class="guest-link">I'm only here to order</a>
    </div>
</div>
</body>
</html>
