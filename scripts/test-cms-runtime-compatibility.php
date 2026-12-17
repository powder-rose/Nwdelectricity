<?php
/**
 * Verify the CMS startup and real error-log formatting with synthetic data.
 * No database, network, CMS bootstrap, or real log file is used.
 */
define('DIAFAN', 1);
define('IS_HTTPS', false);
$testPassword = bin2hex(random_bytes(16));
define('DB_URL', 'mysqli://user:' . $testPassword . '@localhost/dbname');
$root = tempnam(sys_get_temp_dir(), 'nwd-cms-runtime-');
if ($root === false || !unlink($root) || !mkdir($root)) {
    throw new RuntimeException('Unable to allocate isolated test directory.');
}
define('ABSOLUTE_PATH', $root . '/');

class Custom
{
    public static function inc($path)
    {
        if ($path !== 'includes/file.php') {
            throw new RuntimeException('Unexpected CMS dependency.');
        }
    }
}

class File
{
    public static function create_dir($path, $absolute)
    {
        $path = ABSOLUTE_PATH . $path;
        if (!is_dir($path) && !mkdir($path, 0700, true)) {
            throw new RuntimeException('Unable to create synthetic log directory.');
        }
    }

    public static function file_size($path)
    {
        return filesize(ABSOLUTE_PATH . $path);
    }

    public static function save_file($content, $path, $append)
    {
        if (file_put_contents(ABSOLUTE_PATH . $path, $content, $append ? FILE_APPEND : 0) === false) {
            throw new RuntimeException('Unable to write synthetic log.');
        }
    }
}

require __DIR__ . '/../includes/core.php';
require __DIR__ . '/../includes/developer.php';

class NwdCoreRuntimeProbe extends Core
{
    public function normalizeRequest()
    {
        $this->magic_quote_off();
    }
}

$previous = array($_GET, $_POST, $_REQUEST);
$checked = 0;
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    $_GET = array('path' => 'C:\\test\\data');
    $_POST = array('text' => "O'Reilly", 'nested' => array('path' => 'a\\b'));
    $_REQUEST = array_merge($_GET, $_POST);
    $expected = array($_GET, $_POST, $_REQUEST);
    $core = new NwdCoreRuntimeProbe();
    $core->normalizeRequest();
    if (array($_GET, $_POST, $_REQUEST) !== $expected) {
        throw new RuntimeException('Request input was unexpectedly modified.');
    }
    $checked++;

    // Explicit addresses avoid reverse DNS during the offline test.
    putenv('REMOTE_ADDR=127.0.0.1');
    putenv('REMOTE_HOST=localhost');
    putenv('HTTP_HOST=localhost');
    putenv('REQUEST_URI=/test');
    Dev::log_error('test:1', 'array trace', array('frame-one', 'frame-two'));
    Dev::log_error('test:2', 'string trace', 'frame-three');
    Dev::log_error('test:3', 'empty trace', '');
    Dev::log_error('test:4', 'connection ' . $testPassword . ' failed', 'mysqli_connect(user,' . $testPassword . ')');
    $method = new ReflectionMethod('Dev', 'log_errors');
    $method->setAccessible(true);
    $method->invoke(null, 'tmp/test.log', false);
    $log = file_get_contents(ABSOLUTE_PATH . 'tmp/test.log');
    foreach (array('frame-one' . PHP_EOL . 'frame-two', 'frame-three', 'empty trace', 'mysqli_connect(...)') as $expectedText) {
        if (strpos($log, $expectedText) === false) {
            throw new RuntimeException('Expected trace or redaction missing from synthetic log.');
        }
        $checked++;
    }
    if (strpos($log, $testPassword) !== false) {
        throw new RuntimeException('Synthetic credential was not redacted.');
    }
    $checked++;

    Dev::$log_errors = array();
    Dev::log_error('test:5', 'appended trace', false);
    $method->invoke(null, 'tmp/test.log', true);
    $appended = file_get_contents(ABSOLUTE_PATH . 'tmp/test.log');
    if (strpos($appended, $log) !== 0 || strpos($appended, 'appended trace') === false) {
        throw new RuntimeException('Synthetic log append failed.');
    }
    $checked++;
} finally {
    restore_error_handler();
    list($_GET, $_POST, $_REQUEST) = $previous;
    if (is_file(ABSOLUTE_PATH . 'tmp/test.log')) {
        unlink(ABSOLUTE_PATH . 'tmp/test.log');
    }
    if (is_dir(ABSOLUTE_PATH . 'tmp')) {
        rmdir(ABSOLUTE_PATH . 'tmp');
    }
    rmdir($root);
}
echo 'CMS_RUNTIME_COMPATIBILITY_OK=' . $checked . PHP_EOL;
