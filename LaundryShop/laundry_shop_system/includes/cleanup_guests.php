<?php
// Guest Account Cleanup Endpoint
// This can be called by a cron job or scheduled task
// Example cron job: 0 2 * * * curl -s "http://localhost/laundry_shop_system/cleanup_guests.php" > /dev/null

require_once __DIR__ . '/includes/db_connect.php';

try {
    // Only allow execution from localhost or specific conditions
    $allowed = false;

    // Allow from localhost
    if (isset($_SERVER['REMOTE_ADDR']) && ($_SERVER['REMOTE_ADDR'] === '127.0.0.1' || $_SERVER['REMOTE_ADDR'] === '::1')) {
        $allowed = true;
    }

    // Allow with a secret key (for security)
    if (isset($_GET['key']) && $_GET['key'] === 'laundry_cleanup_2025') {
        $allowed = true;
    }

    if (!$allowed) {
        http_response_code(403);
        echo "Access denied. This endpoint is for automated cleanup only.\n";
        exit;
    }

    // Calculate the date 1 month ago
    $oneMonthAgo = date('Y-m-d H:i:s', strtotime('-1 month'));

    // Delete old guest accounts
    $stmt = $pdo->prepare("DELETE FROM customers WHERE status = 'Guest' AND created_at < ?");
    $stmt->execute([$oneMonthAgo]);

    $deletedCount = $stmt->rowCount();

    // Log the cleanup
    $logMessage = date('Y-m-d H:i:s') . " - Deleted $deletedCount guest accounts older than 1 month\n";
    file_put_contents(__DIR__ . '/includes/guest_cleanup.log', $logMessage, FILE_APPEND);

    echo "Cleanup completed. Deleted $deletedCount guest accounts.\n";

} catch (Exception $e) {
    http_response_code(500);
    echo "Cleanup error: " . $e->getMessage() . "\n";

    // Log the error
    $errorMessage = date('Y-m-d H:i:s') . " - Cleanup error: " . $e->getMessage() . "\n";
    file_put_contents(__DIR__ . '/includes/guest_cleanup.log', $errorMessage, FILE_APPEND);
}
?>