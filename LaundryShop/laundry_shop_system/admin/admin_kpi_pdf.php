<?php
session_start();
require_once '../includes/db_connect.php';

// Redirect if not logged in
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../index.php");
    exit();
}

// Get month parameter (format: YYYY-MM) or use date range
$month = isset($_GET['month']) ? preg_replace('/[^0-9\-]/', '', $_GET['month']) : date('Y-m');
$startDate = isset($_GET['start']) ? preg_replace('/[^0-9\-]/', '', $_GET['start']) : null;
$endDate = isset($_GET['end']) ? preg_replace('/[^0-9\-]/', '', $_GET['end']) : null;

// If custom date range provided, use it; otherwise use month
if ($startDate && $endDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $monthStart = $startDate;
    $monthEnd = $endDate;
    $periodLabel = date('M d, Y', strtotime($startDate)) . ' to ' . date('M d, Y', strtotime($endDate));
} else {
    // Use month-based range
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $monthStart = $month . '-01';
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $periodLabel = date('F Y', strtotime($monthStart));
}

// Fetch KPI data
try {
    // Total orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $totalOrders = (int)$stmt->fetchColumn() ?? 0;

    // Total revenue
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $totalRevenue = (float)$stmt->fetchColumn() ?? 0;

    // Total weight
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_weight), 0) FROM orders WHERE DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $totalWeight = (float)$stmt->fetchColumn() ?? 0;

    // Avg order value
    $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

    // Completed orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status_id = 3 AND DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $completedOrders = (int)$stmt->fetchColumn() ?? 0;

    // Pending orders
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status_id = 1 AND DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $pendingOrders = (int)$stmt->fetchColumn() ?? 0;

    // Top service
    $stmt = $pdo->query("SELECT s.service_name, COUNT(*) as order_count FROM order_details od JOIN services s ON od.service_id = s.service_id JOIN orders o ON od.order_id = o.order_id WHERE DATE(o.order_date) >= '$monthStart' AND DATE(o.order_date) <= '$monthEnd' GROUP BY s.service_name ORDER BY order_count DESC LIMIT 1");
    $topService = $stmt->fetch(PDO::FETCH_ASSOC);

    // Total customers
    $stmt = $pdo->query("SELECT COUNT(DISTINCT customer_id) FROM orders WHERE DATE(order_date) >= '$monthStart' AND DATE(order_date) <= '$monthEnd'");
    $totalCustomers = (int)$stmt->fetchColumn() ?? 0;

    // Completion rate
    $completionRate = $totalOrders > 0 ? ($completedOrders / $totalOrders) * 100 : 0;
} catch (Exception $e) {
    $totalOrders = 0;
    $totalRevenue = 0;
    $totalWeight = 0;
    $avgOrderValue = 0;
    $completedOrders = 0;
    $pendingOrders = 0;
    $topService = null;
    $totalCustomers = 0;
    $completionRate = 0;
}

// Generate PDF content as HTML (browser-printable and saveable as PDF)
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>KPI Report - ' . htmlspecialchars($month) . '</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; color: #333; background: #fff; padding: 20px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #007bff; padding-bottom: 15px; }
        .header h1 { color: #007bff; font-size: 28px; margin-bottom: 5px; }
        .header p { color: #666; font-size: 14px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
        @media (max-width: 768px) { .kpi-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 480px) { .kpi-grid { grid-template-columns: 1fr; } }
        .kpi-card { background: #f9f9f9; border: 1px solid #ddd; border-left: 4px solid #007bff; padding: 15px; border-radius: 6px; page-break-inside: avoid; }
        .kpi-card.revenue { border-left-color: #28a745; }
        .kpi-card.avg { border-left-color: #17a2b8; }
        .kpi-card.weight { border-left-color: #ffc107; }
        .kpi-card.completed { border-left-color: #28a745; }
        .kpi-card.pending { border-left-color: #dc3545; }
        .kpi-card.rate { border-left-color: #6f42c1; }
        .kpi-card.customers { border-left-color: #20c997; }
        .kpi-card.service { border-left-color: #e83e8c; }
        .kpi-label { font-size: 11px; text-transform: uppercase; color: #666; font-weight: bold; margin-bottom: 8px; }
        .kpi-value { font-size: 28px; font-weight: bold; color: #007bff; }
        .kpi-card.revenue .kpi-value { color: #28a745; }
        .kpi-card.avg .kpi-value { color: #17a2b8; }
        .kpi-card.weight .kpi-value { color: #ffc107; }
        .kpi-card.completed .kpi-value { color: #28a745; }
        .kpi-card.pending .kpi-value { color: #dc3545; }
        .kpi-card.rate .kpi-value { color: #6f42c1; }
        .kpi-card.customers .kpi-value { color: #20c997; }
        .kpi-card.service .kpi-value { color: #e83e8c; }
        .kpi-card.service .kpi-detail { font-size: 12px; color: #666; margin-top: 4px; }
        .footer { text-align: center; margin-top: 30px; font-size: 12px; color: #999; border-top: 1px solid #ddd; padding-top: 15px; }
        .no-print { display: none; }
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>KPI Report</h1>
        <p>Period: <?= htmlspecialchars($periodLabel) ?></p>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Total Orders</div>
            <div class="kpi-value">' . $totalOrders . '</div>
        </div>

        <div class="kpi-card revenue">
            <div class="kpi-label">Total Revenue</div>
            <div class="kpi-value">₱' . number_format($totalRevenue, 2) . '</div>
        </div>

        <div class="kpi-card avg">
            <div class="kpi-label">Avg Order Value</div>
            <div class="kpi-value">₱' . number_format($avgOrderValue, 2) . '</div>
        </div>

        <div class="kpi-card weight">
            <div class="kpi-label">Weight Processed</div>
            <div class="kpi-value">' . number_format($totalWeight, 2) . '</div>
            <div style="font-size: 12px; color: #666; margin-top: 4px;">kg</div>
        </div>

        <div class="kpi-card completed">
            <div class="kpi-label">Completed Orders</div>
            <div class="kpi-value">' . $completedOrders . '</div>
        </div>

        <div class="kpi-card pending">
            <div class="kpi-label">Pending Orders</div>
            <div class="kpi-value">' . $pendingOrders . '</div>
        </div>

        <div class="kpi-card rate">
            <div class="kpi-label">Completion Rate</div>
            <div class="kpi-value">' . number_format($completionRate, 1) . '%</div>
        </div>

        <div class="kpi-card customers">
            <div class="kpi-label">Total Customers</div>
            <div class="kpi-value">' . $totalCustomers . '</div>
        </div>

        <div class="kpi-card service">
            <div class="kpi-label">Top Service</div>
            <div class="kpi-value">' . htmlspecialchars($topService['service_name'] ?? 'N/A') . '</div>
            <div class="kpi-detail">' . ($topService['order_count'] ?? 0) . ' orders</div>
        </div>
    </div>

    <div class="footer">
        <p>Generated on ' . date('F d, Y \a\t g:i A') . '</p>
        <p style="margin-top: 10px; font-size: 10px;">Use your browser\'s print function (Ctrl+P or Cmd+P) to save as PDF</p>
    </div>
    
    <script>
        // Auto-open print dialog on page load
        window.addEventListener(\'load\', function() {
            setTimeout(function() {
                window.print();
            }, 500);
        });
    </script>
</body>
</html>';

// Use a simple HTML-to-PDF approach: output as HTML that browser can print/save as PDF
header('Content-Type: text/html; charset=utf-8');
echo $html;
exit();
?>
