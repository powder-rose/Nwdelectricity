<?php
/** Offline checks for the CMS session adapter and lazy language cache. */
define('DIAFAN', 1);
define('MOBILE_VERSION', false);
define('REVATIVE_PATH', '/');
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

abstract class Diafan
{
    public $diafan;
    protected $cache;

    public function __construct(&$diafan)
    {
        $this->diafan = &$diafan;
    }
}

abstract class Model extends Diafan {}

class Dev
{
    public static $shutdown = array();

    public static function register_shutdown_function($callback)
    {
        self::$shutdown[] = $callback;
    }
}

class DB
{
    public static $queries = array();
    public static $saved = '';
    public static $exists = false;
    public static $languageReads = 0;

    public static function query_fetch_array($query, ...$args)
    {
        return self::$exists ? array('session_id' => $args[0], 'user_agent' => getenv('HTTP_USER_AGENT')) : false;
    }

    public static function query_fetch_object($query, ...$args)
    {
        return (object) array('id' => 42, 'session' => self::$saved);
    }

    public static function query($query, ...$args)
    {
        self::$queries[] = array($query, $args);
        if (strpos($query, 'INSERT INTO {sessions}') === 0) {
            self::$saved = $args[4];
            self::$exists = true;
        }
        return true;
    }

    public static function affected_rows()
    {
        return 3;
    }

    public static function query_fetch_all($query)
    {
        self::$languageReads++;
        return array(array('id' => 1, 'base_site' => 1, 'base_admin' => 1));
    }
}

class NwdSessionUsers
{
    public $id = 42;

    public function set($user)
    {
        $this->id = $user->id;
    }
}

function verify($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require __DIR__ . '/../includes/session.php';
require __DIR__ . '/../modules/languages/languages.inc.php';

putenv('HTTP_HOST=localhost');
putenv('HTTP_USER_AGENT=NWD-offline-probe');
putenv('REMOTE_ADDR=127.0.0.1');
$_POST = $_COOKIE = array();
$cms = (object) array('_users' => new NwdSessionUsers());
$session = new Session($cms);
verify($session instanceof SessionHandlerInterface, 'Session must implement the PHP interface.');
verify($session->prepare() === null, 'Empty legacy session configuration must be accepted.');
verify($session->prepare('test') === 'test', 'Explicit legacy session configuration must be preserved.');

$session->init();
verify(session_status() === PHP_SESSION_ACTIVE, 'Unable to start synthetic session.');
verify($session->id !== '', 'Missing session id.');
$_SESSION['probe'] = 'example';
session_write_close();
verify(strpos(DB::$saved, 'example') !== false, 'Session was not written.');
verify(Dev::$shutdown === array('session_write_close'), 'Legacy shutdown registration changed.');

$_COOKIE[$session->name] = $session->id;
session_id($session->id);
$cms->_users->id = 0;
$session->init();
verify($_SESSION['probe'] === 'example' && $cms->_users->id === 42, 'Session restore failed.');
session_write_close();

$before = time();
verify($session->gc(60) === 3, 'GC must return affected rows.');
$gc = end(DB::$queries);
verify($gc[0] === 'DELETE FROM {sessions} WHERE timestamp<%d' &&
    $gc[1][0] >= $before - 604800 && $gc[1][0] <= time() - 604800, 'GC retention changed.');
verify($session->destroy() === true && $cms->_users->id === 0, 'Session destruction failed.');

$languages = new Languages_inc($cms);
$list = $languages->all;
verify($languages->site === 1 && $languages->admin === 1, 'Lazy base language lookup failed.');
$list[0]['page_act'] = 1;
$languages->set_page_languages($list);
verify($languages->all === $list && DB::$languageReads === 1, 'Page language cache was lost.');

restore_error_handler();
echo "CMS_SESSION_RUNTIME_OK\n";
