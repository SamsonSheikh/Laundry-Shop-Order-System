<?php
session_start();
require_once '../includes/db_connect.php';

// Redirect if not logged in
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../index.php");
    exit();
}

$message = "";
$view = isset($_GET['view']) ? $_GET['view'] : 'orders';

// DELETE order (hard delete: remove all traces for the order)
if (isset($_GET['delete'])) {
    $order_id = intval($_GET['delete']);
    try {
        $pdo->beginTransaction();
        // remove inventory usage, payments, details, then order
        $pdo->prepare("DELETE FROM inventory_usage WHERE order_id = ?")->execute([$order_id]);
        $pdo->prepare("DELETE FROM payments WHERE order_id = ?")->execute([$order_id]);
        $pdo->prepare("DELETE FROM order_details WHERE order_id = ?")->execute([$order_id]);
        $pdo->prepare("DELETE FROM orders WHERE order_id = ?")->execute([$order_id]);
        $pdo->commit();
        $message = "Order #$order_id permanently deleted.";
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = "Failed to delete order: " . $e->getMessage();
    }
}

// UPDATE order status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $status_id = intval($_POST['status_id']);
    try {
        $stmt = $pdo->prepare("UPDATE orders SET status_id = ? WHERE order_id = ?");
        $stmt->execute([$status_id, $order_id]);
        $message = "Order #$order_id status updated.";
    } catch (PDOException $e) {
        $message = "Failed to update status: " . $e->getMessage();
    }
}

// CANCEL order (mark cancelled and optionally restore inventory)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['cancel_order'])) {
    $order_id = intval($_POST['order_id']);
    try {
        $pdo->beginTransaction();
        // restore inventory from inventory_usage if present
        $stmt = $pdo->prepare("SELECT item_id, quantity_used FROM inventory_usage WHERE order_id = ?");
        $stmt->execute([$order_id]);
        $usageRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($usageRows) {
            $upd = $pdo->prepare("UPDATE inventory SET quantity = quantity + ? WHERE item_id = ?");
            foreach ($usageRows as $ur) {
                $upd->execute([$ur['quantity_used'], $ur['item_id']]);
            }
        }
        // mark order as cancelled (status_id = 4)
        $stmt = $pdo->prepare("UPDATE orders SET status_id = 4 WHERE order_id = ?");
        $stmt->execute([$order_id]);
        $pdo->commit();
        $message = "Order #$order_id cancelled.";
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = "Failed to cancel order: " . $e->getMessage();
    }
}

// CLEANUP old guest accounts
if (isset($_GET['cleanup_guests'])) {
    try {
        $oneMonthAgo = date('Y-m-d H:i:s', strtotime('-1 month'));
        $stmt = $pdo->prepare("DELETE FROM customers WHERE status = 'Guest' AND created_at < ?");
        $stmt->execute([$oneMonthAgo]);
        $deletedCount = $stmt->rowCount();
        $message = "Cleanup completed: $deletedCount guest accounts deleted.";
    } catch (PDOException $e) {
        $message = "Failed to cleanup guest accounts: " . $e->getMessage();
    }
}

// Service management actions (add / update / delete)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['service_action'])) {
    $act = $_POST['service_action'];
    try {
        if ($act === 'add') {
            $name = trim($_POST['service_name'] ?? '');
            $price = floatval($_POST['price_per_kg'] ?? 0);
            if ($name === '' || $price <= 0) {
                $message = "Service name and price are required.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO services (service_name, price_per_kg) VALUES (?, ?)");
                $stmt->execute([$name, $price]);
                $message = "Service added.";
            }
        } elseif ($act === 'update') {
            $id = intval($_POST['service_id']);
            $name = trim($_POST['service_name'] ?? '');
            $price = floatval($_POST['price_per_kg'] ?? 0);
            if ($name === '' || $price <= 0) {
                $message = "Service name and price are required.";
            } else {
                $stmt = $pdo->prepare("UPDATE services SET service_name = ?, price_per_kg = ? WHERE service_id = ?");
                $stmt->execute([$name, $price, $id]);
                $message = "Service updated.";
            }
        } elseif ($act === 'delete') {
            $id = intval($_POST['service_id']);
            $stmt = $pdo->prepare("DELETE FROM services WHERE service_id = ?");
            $stmt->execute([$id]);
            $message = "Service deleted.";
        }
    } catch (PDOException $e) {
        $message = "Service error: " . $e->getMessage();
    }
}

// Inventory management actions (add / update / delete)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['inventory_action'])) {
    $act = $_POST['inventory_action'];
    try {
        // ensure price_per_unit column exists (add if missing)
        $cols = $pdo->query("SHOW COLUMNS FROM inventory")->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('price_per_unit', $cols, true)) {
            $pdo->exec("ALTER TABLE inventory ADD COLUMN price_per_unit DECIMAL(10,2) DEFAULT 0");
        }

        if ($act === 'add') {
            $name = trim($_POST['item_name'] ?? '');
            $qty = intval($_POST['quantity'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'pcs');
            $price = floatval($_POST['price_per_unit'] ?? 0);
            $stmt = $pdo->prepare("INSERT INTO inventory (item_name, quantity, unit, restock_level, price_per_unit) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $qty, $unit, intval($_POST['restock_level'] ?? 10), $price]);
            $message = "Inventory item added.";
        } elseif ($act === 'update') {
            $id = intval($_POST['item_id']);
            $name = trim($_POST['item_name'] ?? '');
            $qty = intval($_POST['quantity'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'pcs');
            $price = floatval($_POST['price_per_unit'] ?? 0);
            $stmt = $pdo->prepare("UPDATE inventory SET item_name = ?, quantity = ?, unit = ?, restock_level = ?, price_per_unit = ? WHERE item_id = ?");
            $stmt->execute([$name, $qty, $unit, intval($_POST['restock_level'] ?? 10), $price, $id]);
            $message = "Inventory item updated.";
        } elseif ($act === 'delete') {
            $id = intval($_POST['item_id']);
            $stmt = $pdo->prepare("DELETE FROM inventory WHERE item_id = ?");
            $stmt->execute([$id]);
            $message = "Inventory item deleted.";
        }
    } catch (PDOException $e) {
        $message = "Inventory error: " . $e->getMessage();
    }
}

// FETCH orders (include extras summary) and attach customer name/contact
try {
    // detect phone/contact column in customers table
    $custCols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN,0);
    $phoneCandidates = ['phone_number','contact','contact_number','phone'];
    $phoneCol = null;
    foreach ($phoneCandidates as $c) { if (in_array($c, $custCols, true)) { $phoneCol = $c; break; } }
    if (!$phoneCol) $phoneCol = 'phone_number';

    $sql = "SELECT o.order_id, o.total_weight, o.total_amount, o.status_id, o.order_date,
               c.full_name AS customer_name,
               c." . $phoneCol . " AS customer_contact,
               GROUP_CONCAT(DISTINCT s.service_name SEPARATOR ', ') AS services,
               (
                   SELECT GROUP_CONCAT(CONCAT(i.item_name, ' x', iu.quantity_used) SEPARATOR ', ')
                   FROM inventory_usage iu
                   JOIN inventory i ON iu.item_id = i.item_id
                   WHERE iu.order_id = o.order_id
               ) AS extras
        FROM orders o
        LEFT JOIN customers c ON o.customer_id = c.customer_id
        LEFT JOIN order_details od ON o.order_id = od.order_id
        LEFT JOIN services s ON od.service_id = s.service_id
        GROUP BY o.order_id
        ORDER BY o.order_id DESC";

    $stmt = $pdo->query($sql);
    $all_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Separate current and old orders
    $today = date('Y-m-d');
    $current_orders = [];
    $old_orders = [];

    foreach ($all_orders as $order) {
        $order_date = date('Y-m-d', strtotime($order['order_date']));
        if ($order_date === $today) {
            $current_orders[] = $order;
        } else {
            $old_orders[] = $order;
        }
    }

    // Get selected date for old orders (default to yesterday)
    $selected_old_date = isset($_GET['old_date']) ? $_GET['old_date'] : date('Y-m-d', strtotime('-1 day'));
    $filtered_old_orders = array_filter($old_orders, function($order) use ($selected_old_date) {
        return date('Y-m-d', strtotime($order['order_date'])) === $selected_old_date;
    });

} catch (Exception $e) {
    $all_orders = [];
    $current_orders = [];
    $filtered_old_orders = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Dashboard</title>
<style>
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background-color: #f4f6f9;
    display: flex;
}
.sidebar {
    width: 220px;
    background-color: #007bff;
    color: white;
    /* make the sidebar fixed and stretch from top to bottom */
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    padding: 20px 15px;
    overflow: auto;
}
.sidebar h2 {
    text-align: center;
    margin-bottom: 20px;
}
.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 10px;
    border-radius: 6px;
    margin: 5px 0;
}
.sidebar a:hover {
    background-color: #0056b3;
}
.main-content {
    flex: 1;
    padding: 20px;
    /* push main content to the right of fixed sidebar */
    margin-left: 240px;
}
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.logout-btn {
    background-color: #dc3545;
    color: white;
    padding: 8px 15px;
    border: none;
    border-radius: 5px;
    text-decoration: none;
}
.logout-btn:hover {
    background-color: #b02a37;
}
table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    margin-top: 15px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}
th, td {
    padding: 10px;
    border: 1px solid #ddd;
    text-align: center;
}
th {
    background-color: #007bff;
    color: white;
}
.message {
    font-weight: bold;
    text-align: center;
    margin-bottom: 10px;
}
.success { color: green; }
.error { color: red; }
</style>
</head>
<body>

<div class="sidebar">
    <h2>Admin</h2>
    <a href="admin_dashboard.php">Manage Orders</a>
    <a href="admin_dashboard.php?view=kpi">KPI</a>
    <a href="admin_dashboard.php?view=inventory">Manage Services and Inventory</a>
    <a href="admin_dashboard.php?view=customers">Customers</a>
    <hr>
    <a href="logout.php" class="logout-btn">Logout</a>
</div>

<div class="main-content">
<header>
    <h1>Order Management</h1>
    <p>Welcome, <b><?= htmlspecialchars($_SESSION['admin_username']) ?></b></p>
</header>

<?php if ($message): ?>
<div class="message <?= strpos($message, '') !== false ? 'success' : 'error' ?>">
    <?= htmlspecialchars($message) ?>
</div>
<?php endif; ?>
<?php if ($view === 'kpi'): ?>
    <?php
    // KPI: Key Performance Indicators with date range support
    $today = date('Y-m-d');
    
    // Get date range from GET parameters or use default (current month)
    $startDate = isset($_GET['start']) ? preg_replace('/[^0-9\-]/', '', $_GET['start']) : date('Y-m-01');
    $endDate = isset($_GET['end']) ? preg_replace('/[^0-9\-]/', '', $_GET['end']) : $today;
    
    // Validate dates
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) $startDate = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) $endDate = $today;
    
    // Ensure start date is not after end date
    if ($startDate > $endDate) {
        $temp = $startDate;
        $startDate = $endDate;
        $endDate = $temp;
    }

    // Total orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $totalOrders = (int)$stmt->fetchColumn() ?? 0;

    // Total revenue
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $totalRevenue = (float)$stmt->fetchColumn() ?? 0;

    // Total weight processed
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_weight), 0) FROM orders WHERE DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $totalWeight = (float)$stmt->fetchColumn() ?? 0;

    // Average order value
    $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

    // Completed orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status_id = 3 AND DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $completedOrders = (int)$stmt->fetchColumn() ?? 0;

    // Pending orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status_id = 1 AND DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $pendingOrders = (int)$stmt->fetchColumn() ?? 0;

    // Top service
    $stmt = $pdo->query("SELECT s.service_name, COUNT(*) as order_count FROM order_details od JOIN services s ON od.service_id = s.service_id JOIN orders o ON od.order_id = o.order_id WHERE DATE(o.order_date) >= '$startDate' AND DATE(o.order_date) <= '$endDate' GROUP BY s.service_name ORDER BY order_count DESC LIMIT 1");
    $topService = $stmt->fetch(PDO::FETCH_ASSOC);

    // Total customers
    $stmt = $pdo->query("SELECT COUNT(DISTINCT customer_id) FROM orders WHERE DATE(order_date) >= '$startDate' AND DATE(order_date) <= '$endDate'");
    $totalCustomers = (int)$stmt->fetchColumn() ?? 0;

    // Completion rate
    $completionRate = $totalOrders > 0 ? ($completedOrders / $totalOrders) * 100 : 0;
    
    // Format date range for display
    $startFormatted = date('M d, Y', strtotime($startDate));
    $endFormatted = date('M d, Y', strtotime($endDate));
    ?>

    <h2>KPI Dashboard</h2>
    <p>Key Performance Indicators</p>
    
    <div style="background:#fff;padding:16px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:16px">
        <form method="get" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
            <input type="hidden" name="view" value="kpi">
            <label style="display:flex;gap:6px;align-items:center;font-weight:bold">
                Start Date:
                <input type="date" name="start" value="<?= htmlspecialchars($startDate) ?>" style="padding:8px;border:1px solid #ccc;border-radius:4px">
            </label>
            <label style="display:flex;gap:6px;align-items:center;font-weight:bold">
                End Date:
                <input type="date" name="end" value="<?= htmlspecialchars($endDate) ?>" style="padding:8px;border:1px solid #ccc;border-radius:4px">
            </label>
            <button type="submit" style="background:#007bff;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;font-weight:bold">Apply</button>
            <a href="admin_dashboard.php?view=kpi" style="background:#6c757d;color:#fff;padding:8px 16px;border-radius:4px;text-decoration:none;font-weight:bold">Reset</a>
        </form>
    </div>
    
    <div style="background:#e7f3ff;border-left:4px solid #007bff;padding:12px;border-radius:4px;margin-bottom:16px">
        <p style="margin:0;color:#004085;font-weight:bold">Period: <?= $startFormatted ?> to <?= $endFormatted ?></p>
    </div>

    <div style="margin-bottom:16px;display:flex;gap:8px">
        <button onclick="window.print()" style="background:#007bff;color:#fff;border:none;padding:10px 16px;border-radius:6px;cursor:pointer;font-weight:bold">Print</button>
        <a href="admin_dashboard.php?view=kpi&export=pdf" style="display:inline-block;background:#dc3545;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none;font-weight:bold">Export PDF</a>
    </div>

    <div id="kpi-content" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;margin-top:20px">
        <!-- Total Orders -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #007bff">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Total Orders</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#007bff"><?= $totalOrders ?></p>
        </div>

        <!-- Total Revenue -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #28a745">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Total Revenue</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#28a745">₱<?= number_format($totalRevenue, 2) ?></p>
        </div>

        <!-- Average Order Value -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #17a2b8">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Avg Order Value</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#17a2b8">₱<?= number_format($avgOrderValue, 2) ?></p>
        </div>

        <!-- Total Weight Processed -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #ffc107">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Weight Processed</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#ffc107"><?= number_format($totalWeight, 2) ?> kg</p>
        </div>

        <!-- Completed Orders -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #28a745">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Completed Orders</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#28a745"><?= $completedOrders ?></p>
        </div>

        <!-- Pending Orders -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #dc3545">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Pending Orders</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#dc3545"><?= $pendingOrders ?></p>
        </div>

        <!-- Completion Rate -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #6f42c1">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Completion Rate</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#6f42c1"><?= number_format($completionRate, 1) ?>%</p>
        </div>

        <!-- Total Customers -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #20c997">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Total Customers</p>
            <p style="margin:8px 0 0 0;font-size:32px;font-weight:bold;color:#20c997"><?= $totalCustomers ?></p>
        </div>

        <!-- Top Service -->
        <div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-left:4px solid #e83e8c">
            <p style="margin:0;color:#666;font-size:12px;text-transform:uppercase;font-weight:bold">Top Service</p>
            <p style="margin:8px 0 0 0;font-size:24px;font-weight:bold;color:#e83e8c"><?= htmlspecialchars($topService['service_name'] ?? 'N/A') ?></p>
            <p style="margin:4px 0 0 0;font-size:12px;color:#666"><?= $topService['order_count'] ?? 0 ?> orders</p>
        </div>
    </div>

    <style media="print">
        @media print {
            body { margin: 0; padding: 0; background: #fff; }
            .sidebar { display: none; }
            .main-content { margin-left: 0; padding: 20px; }
            button, a { display: none; }
            #kpi-content { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
            #kpi-content > div { page-break-inside: avoid; }
        }
    </style>

    <script>
        // If PDF export requested, trigger via backend
        (function() {
            const params = new URLSearchParams(window.location.search);
            if (params.get('export') === 'pdf') {
                // Redirect to PDF export endpoint with current date range
                const start = params.get('start') || '<?= $startDate ?>';
                const end = params.get('end') || '<?= $endDate ?>';
                window.location.href = 'admin_kpi_pdf.php?start=' + encodeURIComponent(start) + '&end=' + encodeURIComponent(end);
            }
        })();
    </script>

<?php else: ?>

<?php if ($view === 'inventory'): ?>
    <?php
    // load inventory with simple search & pagination
    $q = !empty($_GET['q']) ? trim($_GET['q']) : '';
    $page = max(1, intval($_GET['page'] ?? 1));
    $perPage = 25;
    $offset = ($page - 1) * $perPage;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM inventory")->fetchAll(PDO::FETCH_COLUMN, 0);
        $hasPrice = in_array('price_per_unit', $cols, true);
        if ($q !== '') {
            $like = '%' . $q . '%';
            if ($hasPrice) {
                $stmt = $pdo->prepare("SELECT * FROM inventory WHERE item_name LIKE ? ORDER BY item_name ASC LIMIT ? OFFSET ?");
                $stmt->execute([$like, $perPage, $offset]);
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE item_name LIKE ?");
                $countStmt->execute([$like]);
            } else {
                $stmt = $pdo->prepare("SELECT item_id, item_name, quantity, unit, restock_level FROM inventory WHERE item_name LIKE ? ORDER BY item_name ASC LIMIT ? OFFSET ?");
                $stmt->execute([$like, $perPage, $offset]);
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE item_name LIKE ?");
                $countStmt->execute([$like]);
            }
        } else {
            if ($hasPrice) {
                $stmt = $pdo->prepare("SELECT * FROM inventory ORDER BY item_name ASC LIMIT ? OFFSET ?");
                $stmt->execute([$perPage, $offset]);
                $countStmt = $pdo->query("SELECT COUNT(*) FROM inventory");
            } else {
                $stmt = $pdo->prepare("SELECT item_id, item_name, quantity, unit, restock_level FROM inventory ORDER BY item_name ASC LIMIT ? OFFSET ?");
                $stmt->execute([$perPage, $offset]);
                $countStmt = $pdo->query("SELECT COUNT(*) FROM inventory");
            }
        }
        $inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totalItems = $countStmt ? (int)$countStmt->fetchColumn() : count($inventory);
        $totalPages = max(1, ceil($totalItems / $perPage));
    } catch (Exception $e) {
        $inventory = [];
        $totalItems = 0;
        $totalPages = 1;
    }
    // low stock items for admin alert
    try {
        $lowStmt = $pdo->query("SELECT item_id, item_name, quantity, restock_level FROM inventory WHERE quantity <= restock_level ORDER BY quantity ASC LIMIT 10");
        $lowStock = $lowStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $lowStock = [];
    }
    ?>

    <h2>Manage Services and Inventory</h2>
    <p>Manage laundry services and inventory items used for orders.</p>

    <!-- SERVICES SECTION -->
    <h3 style="margin-top:20px;border-bottom:2px solid #007bff;padding-bottom:8px">Services</h3>

    <div style="background:#fff;padding:12px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:12px">
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="service_action" value="add">
            <input name="service_name" placeholder="Service name (e.g., Wash & Fold)" required style="padding:8px">
            <input name="price_per_kg" type="number" step="0.01" min="0" placeholder="Price per kg" required style="width:130px;padding:8px">
            <button type="submit">Add Service</button>
        </form>
    </div>

    <table style="margin-bottom:20px">
        <tr><th>ID</th><th>Service Name</th><th>Price per kg (₱)</th><th>Actions</th></tr>
        <?php
        try {
            $services_list = $pdo->query("SELECT service_id, service_name, price_per_kg FROM services ORDER BY service_name ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($services_list as $svc):
        ?>
        <tr>
            <td><?= $svc['service_id'] ?></td>
            <td><?= htmlspecialchars($svc['service_name']) ?></td>
            <td>₱<?= number_format($svc['price_per_kg'], 2) ?></td>
            <td>
                <form method="post" style="display:inline-block;">
                    <input type="hidden" name="service_action" value="delete">
                    <input type="hidden" name="service_id" value="<?= $svc['service_id'] ?>">
                    <button onclick="return confirm('Delete service? This may affect existing orders.')" style="background:#dc3545;color:#fff;padding:6px;border-radius:4px">Delete</button>
                </form>
                <form method="post" style="display:inline-block;margin-left:6px">
                    <input type="hidden" name="service_action" value="update">
                    <input type="hidden" name="service_id" value="<?= $svc['service_id'] ?>">
                    <input name="service_name" value="<?= htmlspecialchars($svc['service_name']) ?>" style="padding:4px">
                    <input name="price_per_kg" type="number" step="0.01" value="<?= $svc['price_per_kg'] ?>" style="width:100px;padding:4px">
                    <button type="submit" style="padding:6px">Save</button>
                </form>
            </td>
        </tr>
        <?php
            endforeach;
        } catch (Exception $e) {
            echo '<tr><td colspan="4">Error loading services</td></tr>';
        }
        ?>
    </table>

    <!-- INVENTORY SECTION -->
    <h3 style="border-bottom:2px solid #28a745;padding-bottom:8px">Inventory</h3>

    <?php if (!empty($lowStock)): ?>
        <div style="background:#fff3cd;border:1px solid #ffeeba;padding:10px;margin-bottom:12px;border-radius:6px;color:#856404">
            <strong>Low stock alert:</strong>
            <?php foreach ($lowStock as $ls): ?>
                <div style="margin-top:6px;">• <?= htmlspecialchars($ls['item_name']) ?> — <?= $ls['quantity'] ?> left (restock at <?= $ls['restock_level'] ?>)</div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div style="background:#fff;padding:12px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:12px">
        <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="inventory_action" value="add">
            <input name="item_name" placeholder="Item name" required style="padding:8px">
            <input name="quantity" type="number" value="0" style="width:90px;padding:8px">
            <input name="unit" placeholder="unit (pcs, L)" value="pcs" style="width:110px;padding:8px">
            <input name="price_per_unit" placeholder="Price per unit" style="width:130px;padding:8px">
            <input name="restock_level" type="number" value="10" style="width:110px;padding:8px">
            <button type="submit">Add Item</button>
        </form>
    </div>

    <table>
    <tr><th>ID</th><th>Name</th><th>Qty</th><th>Unit</th><th>Restock</th><th>Price/Unit</th><th>Actions</th></tr>
    <?php foreach ($inventory as $it): ?>
    <tr>
        <td><?= $it['item_id'] ?></td>
        <td><?= htmlspecialchars($it['item_name']) ?></td>
        <td><?= $it['quantity'] ?></td>
        <td><?= htmlspecialchars($it['unit'] ?? '') ?></td>
        <td><?= $it['restock_level'] ?? '' ?></td>
        <td><?= isset($it['price_per_unit']) ? '₱'.number_format($it['price_per_unit'],2) : '-' ?></td>
        <td>
            <form method="post" style="display:inline-block;">
                <input type="hidden" name="inventory_action" value="delete">
                <input type="hidden" name="item_id" value="<?= $it['item_id'] ?>">
                <button onclick="return confirm('Delete item?')" style="background:#dc3545;color:#fff;padding:6px;border-radius:4px">Delete</button>
            </form>
            <!-- quick edit form -->
            <form method="post" style="display:inline-block;margin-left:6px">
                <input type="hidden" name="inventory_action" value="update">
                <input type="hidden" name="item_id" value="<?= $it['item_id'] ?>">
                <input name="item_name" value="<?= htmlspecialchars($it['item_name']) ?>" style="padding:4px">
                <input name="quantity" type="number" value="<?= $it['quantity'] ?>" style="width:70px;padding:4px">
                <input name="unit" value="<?= htmlspecialchars($it['unit'] ?? '') ?>" style="width:70px;padding:4px">
                <input name="price_per_unit" value="<?= isset($it['price_per_unit']) ? $it['price_per_unit'] : '' ?>" style="width:80px;padding:4px">
                <input name="restock_level" type="number" value="<?= $it['restock_level'] ?? 10 ?>" style="width:70px;padding:4px">
                <button type="submit" style="padding:6px">Save</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </table>

    <?php endif; ?>


    <?php if ($totalPages > 1): ?>
        <div style="margin-top:12px;text-align:center">
            <?php for ($p=1;$p<=$totalPages;$p++): ?>
                <a href="admin_dashboard.php?view=inventory&page=<?= $p ?>&q=<?= urlencode($q) ?>" style="margin:0 4px;padding:6px 8px;border-radius:4px;background:<?= $p==$page? '#007bff':'#f0f0f0' ?>;color:<?= $p==$page? '#fff':'#000' ?>;text-decoration:none"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

<?php endif; ?>
<?php if ($view === 'orders'): ?>

<h2>Current Orders (Today)</h2>
<table>
<tr>
    <th>ID</th><th>Customer</th><th>Contact</th><th>Services</th><th>Extras</th>
    <th>Weight (kg)</th><th>Amount (₱)</th><th>Status</th><th>Actions</th>
</tr>
<?php foreach ($current_orders as $o): ?>
<tr>
    <td><?= $o['order_id'] ?></td>
    <td><?= htmlspecialchars($o['customer_name'] ?? 'N/A') ?></td>
    <td><?= htmlspecialchars($o['customer_contact'] ?? 'N/A') ?></td>
    <td><?= htmlspecialchars($o['services'] ?? '-') ?></td>
    <td><?= htmlspecialchars($o['extras'] ?? '-') ?></td>
    <td><?= $o['total_weight'] ?></td>
    <td><?= $o['total_amount'] ?></td>
    <td>
        <form method="post" style="display:inline;">
            <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
            <select name="status_id">
                <option value="1" <?= $o['status_id']==1?'selected':'' ?>>Pending</option>
                <option value="2" <?= $o['status_id']==2?'selected':'' ?>>Processing</option>
                <option value="3" <?= $o['status_id']==3?'selected':'' ?>>Completed</option>
                <option value="4" <?= $o['status_id']==4?'selected':'' ?>>Cancelled</option>
            </select>
            <button name="update_status">✔</button>
        </form>
    </td>
    <td>
        <form method="post" style="display:inline-block;margin-right:6px;">
            <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
            <button type="submit" name="cancel_order" onclick="return confirm('Cancel order? This will mark it cancelled and restore any used inventory.');" style="background:#ffc107;color:#000;padding:6px;border-radius:4px;border:none;">Cancel</button>
        </form>
        <a href="?delete=<?= $o['order_id'] ?>" onclick="return confirm('Delete order? This will permanently remove the order and cannot be undone.');" class="logout-btn" style="background:#dc3545;">Delete</a>
    </td>
</tr>
<?php endforeach; ?>
</table>

<h2 style="margin-top:40px;">Old Orders</h2>
<div style="background:#fff;padding:12px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:12px">
    <form method="get" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="view" value="orders">
        <label style="font-weight:bold">Select Date:</label>
        <input type="date" name="old_date" value="<?= htmlspecialchars($selected_old_date) ?>" max="<?= date('Y-m-d', strtotime('-1 day')) ?>" style="padding:8px;border:1px solid #ccc;border-radius:4px">
        <button type="submit" style="background:#007bff;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;font-weight:bold">View Orders</button>
    </form>
</div>

<?php if (!empty($filtered_old_orders)): ?>
<table>
<tr>
    <th>ID</th><th>Customer</th><th>Contact</th><th>Services</th><th>Extras</th>
    <th>Weight (kg)</th><th>Amount (₱)</th><th>Status</th><th>Actions</th>
</tr>
<?php foreach ($filtered_old_orders as $o): ?>
<tr>
    <td><?= $o['order_id'] ?></td>
    <td><?= htmlspecialchars($o['customer_name'] ?? 'N/A') ?></td>
    <td><?= htmlspecialchars($o['customer_contact'] ?? 'N/A') ?></td>
    <td><?= htmlspecialchars($o['services'] ?? '-') ?></td>
    <td><?= htmlspecialchars($o['extras'] ?? '-') ?></td>
    <td><?= $o['total_weight'] ?></td>
    <td><?= $o['total_amount'] ?></td>
    <td>
        <form method="post" style="display:inline;">
            <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
            <select name="status_id">
                <option value="1" <?= $o['status_id']==1?'selected':'' ?>>Pending</option>
                <option value="2" <?= $o['status_id']==2?'selected':'' ?>>Processing</option>
                <option value="3" <?= $o['status_id']==3?'selected':'' ?>>Completed</option>
                <option value="4" <?= $o['status_id']==4?'selected':'' ?>>Cancelled</option>
            </select>
            <button name="update_status">✔</button>
        </form>
    </td>
    <td>
        <form method="post" style="display:inline-block;margin-right:6px;">
            <input type="hidden" name="order_id" value="<?= $o['order_id'] ?>">
            <button type="submit" name="cancel_order" onclick="return confirm('Cancel order? This will mark it cancelled and restore any used inventory.');" style="background:#ffc107;color:#000;padding:6px;border-radius:4px;border:none;">Cancel</button>
        </form>
        <a href="?delete=<?= $o['order_id'] ?>" onclick="return confirm('Delete order? This will permanently remove the order and cannot be undone.');" class="logout-btn" style="background:#dc3545;">Delete</a>
    </td>
</tr>
<?php endforeach; ?>
</table>
<?php else: ?>
<p style="color:#666;font-style:italic">No orders found for the selected date.</p>
<?php endif; ?>

<?php endif; ?>
<?php if ($view === 'customers'): ?>

    <?php
    // Load customers and normalize contact display key (support multiple schema variants)
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM customers")->fetchAll(PDO::FETCH_COLUMN, 0);
        $phoneCandidates = ['phone_number','contact','contact_number','phone'];
        $phoneCol = null;
        foreach ($phoneCandidates as $pc) { if (in_array($pc, $cols, true)) { $phoneCol = $pc; break; } }
        if (!$phoneCol) $phoneCol = 'phone_number';

        $cstmt = $pdo->query("SELECT * FROM customers ORDER BY customer_id DESC");
        $customers = $cstmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($customers as &$cc) {
            $cc['contact'] = $cc[$phoneCol] ?? ($cc['contact'] ?? '');
        }
        unset($cc);
    } catch (Exception $e) {
        $customers = [];
    }
    ?>

    <h2>Customers</h2>

    <div style="margin-bottom: 15px;">
        <a href="?cleanup_guests=1" onclick="return confirm('This will delete all guest accounts older than 1 month. Continue?')" style="background:#dc3545;color:#fff;padding:8px 12px;text-decoration:none;border-radius:4px;">Cleanup Old Guest Accounts</a>
        <span style="margin-left: 15px; font-size: 12px; color: #666;">Deletes guest accounts older than 1 month</span>
    </div>

    <table>
        <tr><th>ID</th><th>Name</th><th>Contact</th><th>Status</th></tr>
        <?php foreach ($customers as $c): ?>
            <tr>
                <td><?= $c['customer_id'] ?></td>
                <td><?= htmlspecialchars($c['full_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($c['contact'] ?? '') ?></td>
                <td><?= htmlspecialchars($c['status'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

<?php endif; ?>
