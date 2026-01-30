<?php
session_start();
require_once __DIR__ . '/includes/db_connect.php';

$message = '';
// Support optional redirect parameter so users return to intended page after login
$redirect = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirect = trim($_POST['redirect'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($contact === '' || $password === '') {
        $message = 'Please fill all fields.';
    } else {
        try {
            // detect phone/contact column like signup.php so different schemas work
            $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN,0);
            $phoneCandidates = ['phone_number','contact','contact_number','phone'];
            $phoneCol = null;
            foreach ($phoneCandidates as $c) { if (in_array($c, $cols, true)) { $phoneCol = $c; break; } }
            if (!$phoneCol) { $phoneCol = 'phone_number'; }

            $stmt = $pdo->prepare("SELECT customer_id, full_name, password_hash FROM customers WHERE " . $phoneCol . " = ? LIMIT 1");
            $stmt->execute([$contact]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$u || !isset($u['password_hash']) || !password_verify($password, $u['password_hash'])) {
                $message = 'Invalid contact or password.';
            } else {
                $_SESSION['customer_id'] = $u['customer_id'];
                $_SESSION['customer_name'] = $u['full_name'];
                // Validate redirect is a local page to avoid open redirects
                if ($redirect && strpos($redirect, '..') === false && strpos($redirect, 'http') === false) {
                    header('Location: client/' . $redirect);
                } else {
                    header('Location: client/order_portal.php');
                }
                exit();
            }
        } catch (Exception $e) {
            $message = 'Login failed: ' . $e->getMessage();
        }
    }
} else {
    // GET request: store any redirect param for form
    $redirect = trim($_GET['redirect'] ?? '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Login</title>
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
        .redirect-msg{font-size:14px;color:#666;margin-top:10px;text-align:center}
    </style>
</head>
<body>
<div style="background:#f8fafc;padding:12px 18px;border-bottom:1px solid #e6e9ef;margin-bottom:14px;font-family:Arial,sans-serif;">
    <div style="max-width:1100px;margin:0 auto;display:flex;justify-content:space-between;align-items:center">
        <div style="font-weight:700;color:#007bff;font-size:28px">Laundry Shop</div>
    </div>
</div>
<div class="container">
    <h2>Login</h2>
    <?php if ($message): ?><div class="message"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
        <label>Contact (phone)</label>
        <input name="contact" required>
        <label>Password</label>
        <input name="password" type="password" required>
        <button type="submit">Login</button>
        <?php if ($redirect): ?><p class="redirect-msg">You will be returned to the Order Portal after login.</p><?php endif; ?>
    </form>
    <div class="links">
        No account? <a href="client/signup.php">Sign up</a> | <a href="client/order_portal.php?guest=1" class="guest-link">I'm only here to order</a> | <a href="admin/login.php" style="font-size:10px;color:#ccc;">Admin</a>
    </div>
</div>
</body>
</html>
