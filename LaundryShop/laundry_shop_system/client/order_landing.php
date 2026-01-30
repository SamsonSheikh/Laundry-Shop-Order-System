<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

$message = '';
$order = null;
$order_details = [];

// Handle cancellation from logged-in customer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order']) && !empty($_POST['order_id'])) {
    $cancel_id = intval($_POST['order_id']);
    try {
        // check order exists and is pending
        $stmt = $pdo->prepare("SELECT order_id, status_id, customer_id FROM orders WHERE order_id = ? LIMIT 1");
        $stmt->execute([$cancel_id]);
        $ord = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ord) {
            $message = 'Order not found.';
        } elseif ($ord['status_id'] != 1) {
            $message = 'Order cannot be cancelled.';
        } else {
            // verify ownership
            $allowed = false;
            if (!empty($_SESSION['customer_id'])) {
                if (!empty($ord['customer_id']) && $ord['customer_id'] == $_SESSION['customer_id']) $allowed = true;
            }
            if ($allowed) {
                $pdo->beginTransaction();
                // restore inventory used by extras
                $u = $pdo->prepare("SELECT item_id, quantity_used FROM inventory_usage WHERE order_id = ?");
                $u->execute([$cancel_id]);
                $rows = $u->fetchAll(PDO::FETCH_ASSOC);
                if ($rows) {
                    $upd = $pdo->prepare("UPDATE inventory SET quantity = quantity + ? WHERE item_id = ?");
                    foreach ($rows as $r) $upd->execute([$r['quantity_used'],$r['item_id']]);
                }
                // mark cancelled (Status ID 4)
                $pdo->prepare("UPDATE orders SET status_id = 4 WHERE order_id = ?")->execute([$cancel_id]);
                $pdo->commit();
                
                // Redirect to refresh the state and show the Cancelled box
                header('Location: order_landing.php?order_id=' . $cancel_id . '&cancelled=1');
                exit;
            } else {
                $message = 'You are not authorized to cancel this order.';
            }
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = 'Cancellation failed: ' . $e->getMessage();
    }
}

// If an order_id is provided in GET, or form submitted with order_id/contact, try to fetch
$prefill_order_id = '';
if (!empty($_GET['order_id'])) {
    $prefill_order_id = preg_replace('/[^0-9]/', '', $_GET['order_id']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prefill_order_id = !empty($_POST['order_id']) ? preg_replace('/[^0-9]/', '', $_POST['order_id']) : $prefill_order_id;
}

if (!empty($prefill_order_id) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $searchOrderId = !empty($prefill_order_id) ? intval($prefill_order_id) : null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $searchOrderId = !empty($_POST['order_id']) ? intval($_POST['order_id']) : $searchOrderId;
    }

    try {
        $order = null;
        $order_details = [];
        $order_extras = [];
        $customer_row = null;
        
        if ($searchOrderId) {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = ?");
            $stmt->execute([$searchOrderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                $message = 'No order found with ID ' . htmlspecialchars($searchOrderId) . '.';
            }
        }

        if ($order) {
            $stmt = $pdo->prepare("SELECT od.*, s.service_name FROM order_details od LEFT JOIN services s ON od.service_id = s.service_id WHERE od.order_id = ?");
            $stmt->execute([$order['order_id']]);
            $order_details = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (!empty($order['customer_id'])) {
                try {
                    $cstmt = $pdo->prepare("SELECT * FROM customers WHERE customer_id = ? LIMIT 1");
                    $cstmt->execute([$order['customer_id']]);
                    $customer_row = $cstmt->fetch(PDO::FETCH_ASSOC);
                } catch (Exception $e) {
                    $customer_row = null;
                }
            }
            
            try {
                $stmt = $pdo->prepare("SELECT iu.*, i.item_name, i.unit, i.price_per_unit FROM inventory_usage iu LEFT JOIN inventory i ON iu.item_id = i.item_id WHERE iu.order_id = ?");
                $stmt->execute([$order['order_id']]);
                $order_extras = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $order_extras = [];
            }
        }
    } catch (PDOException $e) {
        $message = 'Database error: ' . $e->getMessage();
    }
}

// RANDOMIZED LETTERS FOR RECEIPT
$random_code = substr(str_shuffle("ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"), 0, 8);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Order Landing</title>
    <style>
        body{font-family:Arial,Helvetica,sans-serif;background:#f3f6fb;margin:0;padding:0}
        .wrap{max-width:1200px;margin:28px auto;display:grid;grid-template-columns:1fr 350px;gap:20px;padding:20px}
        .main{background:#fff;padding:22px;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,.06)}
        .sidebar{background:#fff;padding:22px;border-radius:10px;box-shadow:0 6px 18px rgba(0,0,0,.06);max-height:fit-content}
        @media (max-width:768px){.wrap{grid-template-columns:1fr}}
        h1{color:#007BFF;margin-top:0}
        h3{color:#333;margin-top:16px;margin-bottom:8px;border-bottom:2px solid #007BFF;padding-bottom:6px}
        .form-row{display:flex;gap:8px;margin-bottom:12px;align-items:center}
        input[type=text]{padding:8px;border:1px solid #ccc;border-radius:6px}
        input[name=order_id]{width:160px}
        button{padding:8px 12px;background:#007BFF;color:#fff;border:none;border-radius:6px;cursor:pointer}
        button:hover{background:#0056b3}
        .msg{font-weight:600;margin-bottom:12px}
        
        .cancel-box { background: #fff5f5; color: #c53030; border: 1px solid #feb2b2; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; display: flex; align-items: center; gap: 10px; }
        .cancel-box::before { content: '✕'; background: #c53030; color: #fff; width: 20px; height: 20px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; font-size: 12px; }

        table{width:100%;border-collapse:collapse;margin-top:14px}
        th,td{padding:10px;border:1px solid #e6e6e6;text-align:left;font-size:13px}
        th{background:#f9f9f9;font-weight:bold}
        .status{font-weight:700;color:#333}
        .pickup{color:green;font-weight:700}
        .note{color:#555;margin-top:12px}
        .history-item{padding:12px;background:#f9f9f9;border-left:4px solid #007BFF;margin-bottom:10px;border-radius:4px;cursor:pointer;transition:all 0.3s}
        .history-item:hover{background:#eff5ff;border-left-color:#0056b3;box-shadow:0 2px 8px rgba(0,0,0,0.08)}
        .history-item-title{font-weight:bold;color:#333;font-size:13px;margin-bottom:6px}
        .history-item-detail{font-size:12px;color:#666;margin-bottom:4px;line-height:1.4}
        .repeat-btn{background:none;border:1px solid #007BFF;color:#007BFF;padding:5px 10px;border-radius:3px;cursor:pointer;font-size:11px;margin-top:8px;transition:all 0.2s;width:100%;font-weight:600}
        .repeat-btn:hover{background:#007BFF;color:white}
        .no-history{text-align:center;color:#999;font-size:13px;padding:20px 10px}

        /* RECEIPT STYLES */
        #printableReceipt { display: none; }
        @media print {
            body * { visibility: hidden; }
            #printableReceipt, #printableReceipt * { visibility: visible; }
            #printableReceipt { 
                display: block; 
                position: absolute; 
                left: 0; top: 0; 
                width: 300px; 
                padding: 20px;
                font-family: 'Courier New', monospace;
                border: 1px dashed #000;
            }
            .no-print { display: none !important; }
        }
    </style>
    <meta name="viewport" content="width=device-width,initial-scale=1">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="wrap">
    <div class="main">
        <h1>Order Confirmation / Lookup</h1>

        <?php if ($order && (int)$order['status_id'] === 4): ?>
            <div class="cancel-box">Order cancelled</div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="msg" style="color:#d00"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="post" style="margin-bottom:8px" class="no-print">
            <div class="form-row">
                <input type="text" name="order_id" placeholder="Order ID (e.g. 123)" value="<?= htmlspecialchars($prefill_order_id) ?>">
                <button type="submit">Lookup</button>
                <?php 
                // ONLY SHOW PRINT BUTTON IF ORDER EXISTS AND IS NOT CANCELLED (Status 4)
                if ($order && (int)$order['status_id'] !== 4): ?>
                    <button type="button" onclick="window.print()" style="background:#28a745; margin-left:10px;">Print Receipt</button>
                <?php endif; ?>
            </div>
        </form>

        <?php if (!$order): ?>
            <div style="margin-top:8px;text-align:center" class="no-print">
                <a href="order_portal.php" style="display:inline-block;padding:10px 16px;background:#28a745;color:#fff;border-radius:6px;text-decoration:none">Make an order</a>
            </div>
        <?php endif; ?>

        <?php if ($order): ?>
            
            <?php 
            // ONLY INCLUDE THE HIDDEN PRINTABLE CONTENT IF NOT CANCELLED
            if ((int)$order['status_id'] !== 4): ?>
            <div id="printableReceipt">
                <div style="text-align:center; border-bottom:1px solid #000; padding-bottom:10px; margin-bottom:10px;">
                    <h2 style="margin:0">LAUNDRY SERVICE</h2>
                    <p style="margin:5px 0">Receipt for Order #<?= $order['order_id'] ?></p>
                </div>
                <p><strong>Customer:</strong> <?= htmlspecialchars($customer_row['full_name'] ?? 'Guest') ?></p>
                <p><strong>Date:</strong> <?= date('Y-m-d H:i', strtotime($order['order_date'])) ?></p>
                <hr>
                <p><strong>Total Weight:</strong> <?= $order['total_weight'] ?> kg</p>
                <p><strong>Total Amount:</strong> ₱<?= number_format($order['total_amount'], 2) ?></p>
                <hr>
                <div style="text-align:center; margin-top:20px;">
                    <p style="margin:0; font-size:12px;">Security Verification Code:</p>
                    <h3 style="margin:5px 0; letter-spacing:2px;"><?= $random_code ?></h3>
                    <p style="font-size:10px; color:#555;">Thank you for your order!</p>
                </div>
            </div>
            <?php endif; ?>

            <?php
                $status_label = 'Unknown';
                $pickup_msg = '';
                if (isset($order['status_id'])) {
                    $map = [1=>'Pending', 2=>'Processing', 3=>'Completed', 4=>'Cancelled'];
                    $status_label = $map[$order['status_id']] ?? 'Unknown';
                    if ((int)$order['status_id'] === 3) {
                        $pickup_msg = 'Completed — Please pick up your order and pay the fee of ₱' . number_format($order['total_amount'],2) . '.';
                    }
                }
            ?>
            
            <?php if (!empty($_SESSION['customer_id']) && (int)$order['status_id'] === 1): ?>
                <form method="post" style="margin-top:8px" class="no-print">
                    <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                    <button type="submit" name="cancel_order" style="background:#dc3545" onclick="return confirm('Cancel this order?');">Cancel Order</button>
                </form>
            <?php endif; ?>

            <div style="margin-top:15px">
                <p><strong>Order ID:</strong> #<?= htmlspecialchars($order['order_id']) ?></p>
                <p><strong>Name:</strong> <?= htmlspecialchars($customer_row['full_name'] ?? '-') ?></p>
                <?php
                    $contact_display = '-';
                    if (!empty($customer_row)) {
                        $phoneCols = ['phone_number','contact','contact_number','phone'];
                        foreach ($phoneCols as $pc) {
                            if (!empty($customer_row[$pc])) { $contact_display = $customer_row[$pc]; break; }
                        }
                    }
                ?>
                <p><strong>Contact:</strong> <?= htmlspecialchars($contact_display) ?></p>
                <p><strong>Weight:</strong> <?= htmlspecialchars($order['total_weight']) ?> kg</p>
                <p><strong>Amount:</strong> ₱<?= number_format($order['total_amount'],2) ?></p>
                <p class="status"><strong>Status:</strong> 
                    <span style="color: <?= ((int)$order['status_id'] === 4) ? '#c53030' : 'inherit' ?>">
                        <?= htmlspecialchars($status_label) ?>
                    </span>
                </p>
                <?php if ($pickup_msg): ?><p class="pickup"><?= htmlspecialchars($pickup_msg) ?></p><?php endif; ?>

                <h3>Items</h3>
                <table>
                    <thead><tr><th>Service</th><th>Weight (kg)</th><th>Subtotal (₱)</th></tr></thead>
                    <tbody>
                    <?php if ($order_details): foreach ($order_details as $d): ?>
                        <tr>
                            <td><?= htmlspecialchars($d['service_name'] ?? 'Service') ?></td>
                            <td><?= htmlspecialchars($d['weight_kg']) ?></td>
                            <td>₱<?= number_format($d['subtotal'],2) ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="3">No item details available.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                <?php if (!empty($order_extras)): ?>
                    <h3 style="margin-top:12px">Extras</h3>
                    <table>
                        <thead><tr><th>Item</th><th>Qty</th><th>Unit</th><th>Price/Unit (₱)</th></tr></thead>
                        <tbody>
                        <?php foreach ($order_extras as $ex): ?>
                            <tr>
                                <td><?= htmlspecialchars($ex['item_name'] ?? 'Extra') ?></td>
                                <td><?= htmlspecialchars($ex['quantity_used']) ?></td>
                                <td><?= htmlspecialchars($ex['unit'] ?? '') ?></td>
                                <td><?= isset($ex['price_per_unit']) ? '₱'.number_format($ex['price_per_unit'],2) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <div style="margin-top:14px;text-align:center" class="no-print">
                    <a href="order_portal.php" style="display:inline-block;padding:10px 16px;background:#007BFF;color:#fff;border-radius:6px;text-decoration:none">+ Place another order</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="sidebar no-print">
        <?php if (!empty($_SESSION['customer_id'])): ?>
            <h3 style="margin-top:0">Order History</h3>
            <?php
            $history_orders = [];
            try {
                $hist = $pdo->prepare("
                    SELECT o.order_id, o.total_weight, o.total_amount, o.status_id, o.order_date,
                           GROUP_CONCAT(DISTINCT s.service_name SEPARATOR ', ') AS services
                    FROM orders o
                    LEFT JOIN order_details od ON o.order_id = od.order_id
                    LEFT JOIN services s ON od.service_id = s.service_id
                    WHERE o.customer_id = ?
                    GROUP BY o.order_id
                    ORDER BY o.order_date DESC
                    LIMIT 10
                ");
                $hist->execute([$_SESSION['customer_id']]);
                $history_orders = $hist->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) { $history_orders = []; }

            if (!empty($history_orders)):
                foreach ($history_orders as $h):
                    $status_map = [1=>'Pending', 2=>'Processing', 3=>'Completed', 4=>'Cancelled'];
                    $status_text = $status_map[$h['status_id']] ?? 'Unknown';
                    $status_color = ($h['status_id'] == 3) ? '#28a745' : (($h['status_id'] == 4) ? '#dc3545' : '#ffc107');
                    $date_short = date('M d', strtotime($h['order_date']));
            ?>
                <div class="history-item" onclick="document.location.href='order_landing.php?order_id=<?= $h['order_id'] ?>'">
                    <div class="history-item-title">Order #<?= $h['order_id'] ?></div>
                    <div class="history-item-detail" style="color: <?= $status_color ?>; font-weight: bold; font-size: 11px;"><?= htmlspecialchars($status_text) ?></div>
                    <div class="history-item-detail"><?= $date_short ?> | ₱<?= number_format($h['total_amount'], 2) ?> | <?= $h['total_weight'] ?> kg</div>
                    <div class="history-item-detail" style="font-size: 11px; color: #555; margin-top: 6px;">
                        <strong>Services:</strong> <?= htmlspecialchars($h['services'] ?? 'None') ?>
                    </div>
                    <button class="repeat-btn" onclick="event.stopPropagation(); repeatOrder(<?= $h['order_id'] ?>); return false;">Repeat</button>
                </div>
            <?php endforeach; else: ?>
                <div class="no-history">No previous orders found.<br><br><a href="order_portal.php" style="color:#007BFF;text-decoration:none">Start placing orders</a></div>
            <?php endif; ?>
        <?php else: ?>
            <h3 style="margin-top:0">Account Benefits</h3>
            <div style="background:#f9f9f9;padding:20px;border-radius:8px;text-align:center;margin-top:15px;">
                <h4 style="margin:0 0 10px 0;color:#007BFF;">Login or Sign up an account to see order history</h4>
                <div style="display:flex;gap:10px;justify-content:center;">
                    <a href="../index.php" style="display:inline-block;padding:8px 16px;background:#007BFF;color:#fff;border-radius:4px;text-decoration:none;font-size:14px;">Login</a>
                    <a href="signup.php" style="display:inline-block;padding:8px 16px;background:#28a745;color:#fff;border-radius:4px;text-decoration:none;font-size:14px;">Sign Up</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function repeatOrder(orderId) {
    if (!confirm('Repeat this order?')) return;
    window.location.href = 'order_portal.php?repeat=' + encodeURIComponent(orderId);
}
</script>
</body>
</html>