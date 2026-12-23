<?php
/**
 * Verify CMS startup, error-log formatting and cold asset compression.
 * No database, network, CMS bootstrap, or real log/cache file is used.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DIAFAN', 1);
define('IS_HTTPS', false);
define('MOD_DEVELOPER', false);
define('IS_DEMO', false);
define('BASE_PATH', '/');
define('MAIN_DOMAIN', 'example.invalid');
define('REVATIVE_PATH', '');
$testPassword = bin2hex(random_bytes(16));
define('DB_URL', 'mysqli://user:' . $testPassword . '@localhost/dbname');
$root = tempnam(sys_get_temp_dir(), 'nwd-cms-runtime-');
if ($root === false || !unlink($root) || !mkdir($root, 0700)) {
    throw new RuntimeException('Unable to allocate isolated test directory.');
}
define('ABSOLUTE_PATH', $root . '/');

class Custom
{
    public static function inc($path)
    {
        if (!in_array($path, array(
            'includes/file.php',
            'plugins/minify/php5.4/minify.php',
            'plugins/minify/php5.4/css.php',
            'plugins/minify/php5.4/js.php',
            'plugins/minify/php5.4/converter/converter.php',
            'plugins/minify/php5.4/converter/converterinterface.php'
        ), true)) {
            throw new RuntimeException('Unexpected CMS dependency: ' . $path);
        }
        require_once __DIR__ . '/../' . $path;
    }

    public static function path($path)
    {
        return $path;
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
$oldCwd = getcwd();
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) { return false; }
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

    // Exercise the real File::compress(), not the developer-mode shortcut.
    // Use disposable sources and a new cache, including the exact CSS that
    // caused the production failure.
    if (!chdir($root)) { throw new RuntimeException('Cannot enter isolated asset directory.'); }
    foreach (array('css', 'js', 'custom/energo/js', 'adm/css', 'css/custom-theme', 'cache/css', 'cache/js') as $directory) {
        if (!mkdir($root . '/' . $directory, 0700, true)) {
            throw new RuntimeException('Cannot create isolated asset directory.');
        }
    }
    $assets = array(
        'css/jquery.fancybox.min.css',
        'adm/css/errors.css',
        'css/custom-theme/jquery-ui-1.8.18.custom.css',
        'js/jquery.fancybox.min.js',
        'js/imask.js',
        'js/extsrc.js',
        'js/site.js',
        'custom/energo/js/site.js'
    );
    foreach ($assets as $asset) {
        if (!copy(__DIR__ . '/../' . $asset, $root . '/' . $asset)) {
            throw new RuntimeException('Cannot copy test asset: ' . $asset);
        }
        $type = pathinfo($asset, PATHINFO_EXTENSION);
        $cached = File::compress($asset, $type);
        if (!preg_match('~^cache/' . $type . '/[a-f0-9]{32}\\.' . $type . '$~D', $cached)
            || !is_file($root . '/' . $cached) || filesize($root . '/' . $cached) === 0) {
            throw new RuntimeException('Cold compression failed: ' . $asset);
        }
        $before = hash_file('sha256', $root . '/' . $cached);
        $stamp = time() - 120;
        if (!touch($root . '/' . $cached, $stamp)) {
            throw new RuntimeException('Cannot mark cached asset: ' . $asset);
        }
        $warm = File::compress($asset, $type);
        clearstatcache(true, $root . '/' . $cached);
        if ($warm !== $cached || hash_file('sha256', $root . '/' . $cached) !== $before
            || filemtime($root . '/' . $cached) !== $stamp) {
            throw new RuntimeException('Warm asset cache changed: ' . $asset);
        }
        $checked += 2;
    }
    file_put_contents($root . '/css/colors.css', '.fixture { color: #FF0000; background: white; margin: 0px; background-image: url(../images/example.png); }');
    file_put_contents($root . '/css/other.css', '.other { font-weight: bold; }');
    $combined = File::compress(array('css/colors.css', 'css/other.css'), 'css');
    $css = file_get_contents($root . '/' . $combined);
    if ($css !== '.fixture{color:red;background:#fff;margin:0;background-image:url(/images/example.png)}.other{font-weight:700}') {
        throw new RuntimeException('Unexpected minified CSS content: ' . $css);
    }
    $checked++;
    file_put_contents($root . '/js/fixture.js', 'function fixture ( value ) { return value + 1; }');
    $jsPath = File::compress('js/fixture.js', 'js');
    $js = file_get_contents($root . '/' . $jsPath);
    if ($js !== 'function fixture(value){return value+1}') {
        throw new RuntimeException('Unexpected minified JS content: ' . $js);
    }
    $checked++;
    echo 'CMS_MINIFY_COLD_WARM_OK=' . (count($assets) + 2) . PHP_EOL;
} finally {
    restore_error_handler();
    list($_GET, $_POST, $_REQUEST) = $previous;
    chdir($oldCwd);
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir()) { rmdir($item->getPathname()); }
        else { unlink($item->getPathname()); }
    }
    rmdir($root);
}
echo 'CMS_RUNTIME_COMPATIBILITY_OK=' . $checked . PHP_EOL;
