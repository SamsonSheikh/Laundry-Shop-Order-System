<?php
session_start();
require_once __DIR__ . '/../includes/db_connect.php';

// Check if user is logged in or is a guest
$is_guest = isset($_GET['guest']) && $_GET['guest'] == '1';
if (empty($_SESSION['customer_id']) && !$is_guest) {
    $redirect = 'order_portal.php';
    header('Location: ../index.php?redirect=' . urlencode($redirect));
    exit();
}

$message = "";
$services = [];
$logged_in_customer_id = $_SESSION['customer_id'] ?? null;
$logged_in_customer_name = $_SESSION['customer_name'] ?? '';
$is_guest_user = $is_guest && empty($logged_in_customer_id);

// Handle repeat order: pre-populate form from a previous order
$repeat_order_id = null;
$repeat_services = [];
$repeat_weight = 0;
$repeat_extras = [];

if (!empty($_GET['repeat'])) {
    $repeat_order_id = intval($_GET['repeat']);
    try {
        // Fetch the original order
        $stmt = $pdo->prepare("SELECT total_weight FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1");
        $stmt->execute([$repeat_order_id, $logged_in_customer_id]);
        $orig_order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($orig_order) {
            $repeat_weight = $orig_order['total_weight'];
            
            // Fetch services from original order
            $stmt = $pdo->prepare("SELECT service_id FROM order_details WHERE order_id = ?");
            $stmt->execute([$repeat_order_id]);
            $repeat_services = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
            
            // Fetch extras from original order
            $stmt = $pdo->prepare("SELECT item_id, quantity_used FROM inventory_usage WHERE order_id = ?");
            $stmt->execute([$repeat_order_id]);
            $repeat_extras_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($repeat_extras_raw as $ex) {
                $repeat_extras[$ex['item_id']] = $ex['quantity_used'];
            }
        }
    } catch (Exception $e) {
        // Silently ignore repeat errors
    }
}

// Fetch logged-in customer's phone/contact from database
$customer_contact = '';
try {
    $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
    $phoneCandidates = ['phone_number', 'contact', 'contact_number', 'phone'];
    $phoneCol = null;
    foreach ($phoneCandidates as $c) {
        if (in_array($c, $cols, true)) { $phoneCol = $c; break; }
    }
    if (!$phoneCol) { $phoneCol = 'phone_number'; }
    
    $stmt = $pdo->prepare("SELECT full_name, " . $phoneCol . " FROM customers WHERE customer_id = ?");
    $stmt->execute([$logged_in_customer_id]);
    $custData = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($custData) {
        $logged_in_customer_name = $custData['full_name'];
        $customer_contact = $custData[$phoneCol];
    }
} catch (Exception $e) {
    // fallback to session data
}

// Handle form submission (multi-service support, transactional)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $service_ids = isset($_POST['service_ids']) ? array_map('intval', (array)$_POST['service_ids']) : [];
    $weight_kg = floatval($_POST['weight_kg'] ?? 0);
    // Extras: optional inventory items (extras) selected by user
    $extras_ids = isset($_POST['extras_ids']) ? array_map('intval', (array)$_POST['extras_ids']) : [];
    $extras_qty = isset($_POST['extras_qty']) && is_array($_POST['extras_qty']) ? $_POST['extras_qty'] : [];

    // Validation checks
    $customer_name = trim($_POST['customer_name'] ?? '');
    $customer_contact = trim($_POST['customer_contact'] ?? '');
    
    if (empty($service_ids) || $weight_kg <= 0) {
        $message = "Please select services and enter weight.";
    } elseif ($is_guest_user && (empty($customer_name) || empty($customer_contact))) {
        $message = "Please provide your name and contact information.";
    } elseif (!$is_guest_user && empty($logged_in_customer_id)) {
        $message = "Please log in to place an order.";
    } else {
        try {
            // Start transaction
            $pdo->beginTransaction();

            // Handle customer: use existing ID for logged-in users, create temp record for guests
            $customer_id = $logged_in_customer_id;
            if ($is_guest_user) {
                // For guest users, check if a guest account already exists with this contact info
                $phoneCol = 'phone_number'; // Default column name
                $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
                $phoneCandidates = ['phone_number', 'contact', 'contact_number', 'phone'];
                foreach ($phoneCandidates as $c) {
                    if (in_array($c, $cols, true)) { $phoneCol = $c; break; }
                }

                // Check if status column exists
                $hasStatus = in_array('status', $cols, true);
                $hasCreatedAt = in_array('created_at', $cols, true);

                // Try to find existing guest account with same contact info
                $findGuestQuery = "SELECT customer_id FROM customers WHERE " . $phoneCol . " = ?";
                if ($hasStatus) {
                    $findGuestQuery .= " AND status = 'Guest'";
                } else {
                    $findGuestQuery .= " AND password_hash LIKE 'GUEST_%'";
                }

                $stmt = $pdo->prepare($findGuestQuery);
                $stmt->execute([$customer_contact]);
                $existingGuest = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($existingGuest) {
                    // Use existing guest account
                    $customer_id = $existingGuest['customer_id'];

                    // Update the name if it's different (in case they provided a different name)
                    $stmt = $pdo->prepare("UPDATE customers SET full_name = ? WHERE customer_id = ?");
                    $stmt->execute([$customer_name, $customer_id]);
                } else {
                    // Create new guest account
                    $columns = ['full_name', $phoneCol, 'password_hash'];
                    $values = [$customer_name, $customer_contact, 'GUEST_' . time()];

                    if ($hasStatus) {
                        $columns[] = 'status';
                        $values[] = 'Guest';
                    }

                    if ($hasCreatedAt) {
                        $columns[] = 'created_at';
                        $values[] = date('Y-m-d H:i:s');
                    }

                    $placeholders = implode(',', array_fill(0, count($columns), '?'));
                    $stmt = $pdo->prepare("INSERT INTO customers (" . implode(',', $columns) . ") VALUES ($placeholders)");
                    $stmt->execute($values);
                    $customer_id = $pdo->lastInsertId();
                }
            }

            // Fetch prices for selected services
            $priceRows = [];
            if (count($service_ids) > 0) {
                $placeholders = implode(',', array_fill(0, count($service_ids), '?'));
                $stmt = $pdo->prepare("SELECT service_id, price_per_kg FROM services WHERE service_id IN ($placeholders)");
                $stmt->execute($service_ids);
                $priceRows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            }

            // Fetch prices for selected extras (inventory). Ensure price_per_unit exists and lock rows for update.
            $invPriceMap = [];
            $hasInvPrice = false;
            try {
                $invCols = $pdo->query("SHOW COLUMNS FROM inventory")->fetchAll(PDO::FETCH_COLUMN, 0);
                if (!in_array('price_per_unit', $invCols, true)) {
                    // Add price_per_unit column (safe default 0). This is idempotent for older schemas.
                    $pdo->exec("ALTER TABLE inventory ADD COLUMN price_per_unit DECIMAL(10,2) DEFAULT 0");
                    $invCols[] = 'price_per_unit';
                }
                $hasInvPrice = in_array('price_per_unit', $invCols, true);
            } catch (Exception $e) {
                $hasInvPrice = false;
            }
            if (count($extras_ids) > 0) {
                $place = implode(',', array_fill(0, count($extras_ids), '?'));
                if ($hasInvPrice) {
                    // Lock selected inventory rows for update to safely decrement stock
                    $stmt = $pdo->prepare("SELECT item_id, item_name, quantity, price_per_unit FROM inventory WHERE item_id IN ($place) FOR UPDATE");
                    $stmt->execute($extras_ids);
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $invPriceMap = [];
                    $invQtyMap = [];
                    $invNameMap = [];
                    foreach ($rows as $r) {
                        $invPriceMap[$r['item_id']] = $r['price_per_unit'];
                        $invQtyMap[$r['item_id']] = $r['quantity'];
                        $invNameMap[$r['item_id']] = $r['item_name'];
                    }
                } else {
                    // fallback: price 0 if no price column
                    foreach ($extras_ids as $id) { $invPriceMap[$id] = 0; $invQtyMap[$id] = PHP_INT_MAX; $invNameMap[$id] = ''; }
                }
            }

            // Ensure all selected services exist and calculate total
            $total_amount = 0.0;
            foreach ($service_ids as $sid) {
                if (!isset($priceRows[$sid])) {
                    throw new Exception('Selected service not found (id: ' . intval($sid) . ').');
                }
                $subtotal = $priceRows[$sid] * $weight_kg;
                $total_amount += $subtotal;
            }
            // Add extras subtotal and check stock availability
            foreach ($extras_ids as $eid) {
                $qty = isset($extras_qty[$eid]) ? floatval($extras_qty[$eid]) : 1;
                $price = isset($invPriceMap[$eid]) ? floatval($invPriceMap[$eid]) : 0;
                $available = isset($invQtyMap[$eid]) ? floatval($invQtyMap[$eid]) : PHP_INT_MAX;
                if ($available < $qty) {
                    $name = $invNameMap[$eid] ?? ('Item ID ' . $eid);
                    throw new Exception('Insufficient stock for "' . $name . '". Available: ' . $available . ', requested: ' . $qty);
                }
                $total_amount += $price * $qty;
            }

            // Insert new order (include order_date)
            $order_sql = "INSERT INTO orders (customer_id, employee_id, status_id, total_weight, total_amount, order_date)
                          VALUES (?, ?, ?, ?, ?, NOW())";
            $stmt = $pdo->prepare($order_sql);
            $employee_id = 1;
            $status_id = 1;
            $stmt->execute([$customer_id, $employee_id, $status_id, $weight_kg, $total_amount]);

            $order_id = $pdo->lastInsertId();

            // Insert order details for each selected service
            $detail_sql = "INSERT INTO order_details (order_id, service_id, weight_kg, subtotal) VALUES (?, ?, ?, ?)";
            $stmt = $pdo->prepare($detail_sql);
            foreach ($service_ids as $sid) {
                $subtotal = $priceRows[$sid] * $weight_kg;
                $stmt->execute([$order_id, $sid, $weight_kg, $subtotal]);
            }

            // Record inventory extras usage (if any)
            if (count($extras_ids) > 0) {
                $iu_sql = "INSERT INTO inventory_usage (order_id, item_id, quantity_used) VALUES (?, ?, ?)";
                $iu_stmt = $pdo->prepare($iu_sql);
                $dec_stmt = $pdo->prepare("UPDATE inventory SET quantity = GREATEST(quantity - ?, 0) WHERE item_id = ?");
                foreach ($extras_ids as $eid) {
                    $qty = isset($extras_qty[$eid]) ? floatval($extras_qty[$eid]) : 1;
                    $iu_stmt->execute([$order_id, $eid, $qty]);
                    // decrement the inventory quantity safely (non-negative)
                    $dec_stmt->execute([$qty, $eid]);
                }
            }

            $pdo->commit();

            // Notify user and redirect to landing page
            $landingUrl = 'order_landing.php?order_id=' . urlencode($order_id);
            echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
            echo '<meta http-equiv="refresh" content="6;url=' . htmlspecialchars($landingUrl) . '">';
            echo '<title>Order Placed</title>';
            echo '<style>body{font-family:Arial,Helvetica,sans-serif;background:#f3f6fb;margin:0;padding:0}.box{max-width:560px;margin:80px auto;background:#fff;padding:24px;border-radius:10px;box-shadow:0 4px 14px rgba(0,0,0,0.08);text-align:center}.id{font-size:22px;font-weight:700;color:#007BFF}.note{margin-top:12px;color:#333}.btn{display:inline-block;margin-top:18px;padding:10px 14px;background:#007BFF;color:#fff;border-radius:6px;text-decoration:none}</style></head><body>';
            echo '<div class="box">';
            echo '<h2>Order Placed</h2>';
            echo '<p class="note">Thank you, your order was successfully created.</p>';
            echo '<p class="id">Your Order ID: #' . htmlspecialchars($order_id) . '</p>';
            echo '<p class="note">Please remember this Order ID — you can use it to check your order status.</p>';
            echo '<a class="btn" href="' . htmlspecialchars($landingUrl) . '">Check Order Status Now</a>';
            echo '<p style="margin-top:12px;color:#666;font-size:13px">You will be redirected automatically in a few seconds...</p>';
            echo '</div></body></html>';
            exit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = "Error: " . $e->getMessage();
        }
    }
}

// Fetch services for the form
try {
    $stmt = $pdo->query("SELECT service_id, service_name, price_per_kg FROM services");
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $services = [];
    $message = "Error: Unable to load services.";
}
// Fetch inventory extras (if any)
$extras = [];
try {
    // attempt to include price_per_unit if present
    $cols = $pdo->query("SHOW COLUMNS FROM inventory")->fetchAll(PDO::FETCH_COLUMN, 0);
    $hasPrice = in_array('price_per_unit', $cols, true);
    if ($hasPrice) {
        $stmt = $pdo->query("SELECT item_id, item_name, quantity, unit, price_per_unit FROM inventory ORDER BY item_name ASC");
    } else {
        $stmt = $pdo->query("SELECT item_id, item_name, quantity, unit FROM inventory ORDER BY item_name ASC");
    }
    $extras = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $extras = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Laundry Order Portal</title>
<style>
body {
    font-family: Arial, sans-serif;
    background-color: #f3f6fb;
    margin: 0; padding: 0;
}
.container {
    width: 480px; margin: 40px auto; background: #fff;
    border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1);
    padding: 25px;
}
h1 {
    text-align: center; color: #007BFF;
}
form label { display: block; margin-top: 12px; font-weight: bold; }
form input, form select {
    width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;
}
/* Services checkbox list styling */
.services-list { display: flex; flex-direction: column; gap: 8px; margin-top: 6px; }
.service-item { display: flex; align-items: center; gap: 10px; font-weight: normal; }
.service-item input[type="checkbox"] { width: 16px; height: 16px; margin: 0; }
button {
    background-color: #007BFF; color: white; border: none;
    padding: 10px 15px; border-radius: 5px; margin-top: 15px;
    width: 100%; font-size: 16px;
}
button:hover { background-color: #0056b3; cursor: pointer; }
.message {
    text-align: center; font-weight: bold; margin-bottom: 10px;
}
.success { color: green; }
.error { color: red; }
#total-estimate {
    font-weight: bold; color: #333; margin-top: 10px;
    text-align: center; font-size: 18px;
}
</style>
<script>
function calculateEstimate() {
    const checkboxes = document.querySelectorAll('input[name="service_ids[]"]:checked');
    const weight = parseFloat(document.getElementById('weight_kg').value) || 0;
    let total = 0;
    checkboxes.forEach(cb => {
        const price = parseFloat(cb.dataset.price || 0);
        total += price * weight;
    });
    // extras
    const extraCbs = document.querySelectorAll('input[name="extras_ids[]"]:checked');
    extraCbs.forEach(cb => {
        const price = parseFloat(cb.dataset.price || 0);
        const id = cb.value;
        const qtyInput = document.querySelector('input[name="extras_qty[' + id + ']"]');
        const qty = qtyInput ? parseFloat(qtyInput.value) || 0 : 0;
        total += price * qty;
    });
    document.getElementById('total-estimate').textContent = total > 0 ? `Estimated Total: ₱${total.toFixed(2)}` : '';
}

document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('input[name="service_ids[]"]').forEach(cb=>cb.addEventListener('change', calculateEstimate));
    document.querySelectorAll('input[name="extras_ids[]"]').forEach(cb=>cb.addEventListener('change', calculateEstimate));
    document.querySelectorAll('input[name^="extras_qty["]').forEach(q=>q.addEventListener('input', calculateEstimate));
    const weightInput = document.getElementById('weight_kg');
    if (weightInput) weightInput.addEventListener('input', calculateEstimate);
});
</script>
</head>
<body>
<div class="container">
    <h1>Laundry Order Portal</h1>

    <?php if (!empty($message)): ?>
        <div class="message <?= strpos($message, 'Error:') === false ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <?php if ($is_guest_user): ?>
            <label>Your Full Name:</label>
            <input type="text" name="customer_name" required>
            
            <label>Your Contact Number:</label>
            <input type="text" name="customer_contact" required placeholder="e.g. 09161234567">
        <?php else: ?>
            <div style="background:#f9f9f9;padding:12px;border-radius:6px;margin-bottom:16px">
                <p style="margin:0"><strong>Name:</strong> <?= htmlspecialchars($logged_in_customer_name) ?></p>
                <p style="margin:8px 0 0 0"><strong>Contact:</strong> <?= htmlspecialchars($customer_contact) ?></p>
            </div>
        <?php endif; ?>

        <label>Services (choose one or more):</label>
        <div class="services-list">
            <?php foreach ($services as $s): ?>
                <label class="service-item"><input type="checkbox" name="service_ids[]" value="<?= $s['service_id'] ?>" data-price="<?= $s['price_per_kg'] ?>" <?= in_array($s['service_id'], $repeat_services) ? 'checked' : '' ?>> <?= htmlspecialchars($s['service_name']) ?> (₱<?= $s['price_per_kg'] ?>/kg)</label>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($extras)): ?>
            <label>Optional Extras:</label>
            <div class="services-list">
                <?php foreach ($extras as $ex): ?>
                    <?php $eid = $ex['item_id']; $price = isset($ex['price_per_unit']) ? $ex['price_per_unit'] : 0; $is_checked = isset($repeat_extras[$eid]); $repeat_qty = $repeat_extras[$eid] ?? 1; ?>
                    <label class="service-item">
                        <input type="checkbox" name="extras_ids[]" value="<?= $eid ?>" data-price="<?= $price ?>" <?= $is_checked ? 'checked' : '' ?>>
                        <?= htmlspecialchars($ex['item_name']) ?>
                        <?php if (isset($ex['unit'])): ?> (<?= htmlspecialchars($ex['unit']) ?>)<?php endif; ?>
                        <?php if ($price > 0): ?> - ₱<?= number_format($price,2) ?><?php endif; ?>
                        <input type="number" name="extras_qty[<?= $eid ?>]" value="<?= $repeat_qty ?>" min="1" style="width:70px;margin-left:8px;padding:4px;border:1px solid #ccc;border-radius:4px">
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <label>Weight (kg):</label>
        <input type="number" name="weight_kg" id="weight_kg" step="0.1" min="0.1" value="<?= $repeat_weight > 0 ? $repeat_weight : '' ?>" required>

        <div id="total-estimate"></div>

        <button type="submit">Submit Order</button>
    </form>
        <div style="text-align:center;margin-top:12px">
            <a href="order_landing.php" style="display:inline-block;padding:10px 14px;background:#28a745;color:#fff;border-radius:6px;text-decoration:none;margin-right:10px">Check existing order</a>
            <?php if ($is_guest_user): ?>
                <a href="../index.php" style="display:inline-block;padding:10px 14px;background:#007BFF;color:#fff;border-radius:6px;text-decoration:none">Create account to track orders</a>
            <?php endif; ?>
        </div>
</div>
</body>
</html>
