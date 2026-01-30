<?php
// error_handler.php
// Centralized error and exception handler for Laundry Shop System

date_default_timezone_set('Asia/Manila');

// Error log file path
define('ERROR_LOG_FILE', __DIR__ . '/error_log.txt');

// Error logger
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] ERROR: $message" . PHP_EOL;
    file_put_contents(ERROR_LOG_FILE, $logEntry, FILE_APPEND);
}

// Exception handler
function handleException($exception) {
    logError("Uncaught Exception: " . $exception->getMessage());
    http_response_code(500);
    echo "An unexpected error occurred. Please try again later.";
}

// Custom error handler (for warnings, notices, etc.)
function handleError($errno, $errstr, $errfile, $errline) {
    $errorMessage = "PHP Error [{$errno}] in {$errfile} (line {$errline}): {$errstr}";
    logError($errorMessage);
    return true; // Prevent PHP’s default error handler
}

// Register the custom handlers
set_exception_handler('handleException');
set_error_handler('handleError');
?>
