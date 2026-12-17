<?php
/** The invalid administration route must not initialize the public theme. */
define('DIAFAN', 1);
define('IS_ADMIN', 1);
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
ob_start();
register_shutdown_function(function () {
    $body = ob_get_clean();
    if (http_response_code() !== 404 || $body !== '404 Not Found') {
        fwrite(STDERR, "Invalid administration error response.\n");
        exit(1);
    }
    echo "CMS_ADMIN_ERROR_OK\n";
});
require __DIR__ . '/../includes/404.php';
throw new RuntimeException('The 404 handler must terminate the request.');
