<?php
/** Real PHP session lifecycle against a disposable in-memory CMS DB adapter. */
define('DIAFAN', 1);
define('MOBILE_VERSION', false);
define('REVATIVE_PATH', '/');
define('IS_ADMIN', true);
define('IS_DEMO', false);
define('ADMIN_FOLDER', 'admin');
define('BASE_PATH', 'https://example.invalid/');
define('ROUTE_END', '/');
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

abstract class Diafan
{
    public $diafan;
    protected $cache;
    public function __construct(&$diafan) { $this->diafan = &$diafan; }
}
abstract class Model extends Diafan {}
class Dev
{
    public static $shutdown = array();
    public static $is_error = false;
    public static function register_shutdown_function($callback, $param = null)
    {
        self::$shutdown[] = $param === null ? $callback : array($callback, $param);
    }
}
class DB
{
    public static $sessions = array();
    public static $users = array();
    public static $hashes = array();
    private static $nextHash = 1;
    public static $queries = array();
    public static $languageReads = 0;
    private static $affected = 0;

    public static function query_fetch_array($query, ...$args)
    {
        if (strpos($query, 'SELECT session_id, user_agent, timestamp FROM {sessions}') === 0) {
            return self::$sessions[$args[0]] ?? false;
        }
        if (strpos($query, 'SELECT `count` FROM {log}') === 0) { return false; }
        throw new RuntimeException('Unexpected fixture array query');
    }
    public static function query_fetch_object($query, ...$args)
    {
        if (strpos($query, 'SELECT u.*, s.* FROM {users}') === 0) {
            $row = self::$sessions[$args[0]] ?? null;
            if ($row && $row['user_agent'] === $args[1] && $row['timestamp'] >= $args[2] &&
                isset(self::$users[$row['user_id']]) && self::$users[$row['user_id']]['act']) {
                return (object) array_merge(self::$users[$row['user_id']], $row);
            }
            return false;
        }
        throw new RuntimeException('Unexpected fixture object query');
    }
    public static function query_result($query, ...$args)
    {
        if (strpos($query, 'SELECT session FROM {sessions}') === 0) {
            $row = self::$sessions[$args[0]] ?? null;
            return $row && $row['user_agent'] === $args[1] && $row['timestamp'] >= $args[2] &&
                $row['user_id'] === 0 ? $row['session'] : false;
        }
        if (strpos($query, 'SELECT id FROM {sessions_hash} WHERE') === 0) {
            foreach (self::$hashes as $id=>$row) {
                if ($row[0] === $args[0] && $row[1] > $args[1] && $row[2] === $args[2]) { return $id; }
            }
            return false;
        }
        if (strpos($query, 'SELECT password FROM {users} WHERE') === 0) {
            return self::$users[$args[0]]['password'];
        }
        if (strpos($query, 'SELECT id FROM {users} WHERE') === 0) { return false; }
        throw new RuntimeException('Unexpected fixture scalar query');
    }
    public static function query($query, ...$args)
    {
        self::$queries[] = array($query, $args);
        self::$affected = 0;
        if (strpos($query, 'INSERT INTO {sessions}') === 0) {
            if (isset(self::$sessions[$args[0]])) { throw new RuntimeException('Duplicate fixture session ID'); }
            self::$sessions[$args[0]] = array_combine(
                array('session_id','user_id','hostname','user_agent','session','timestamp'), $args);
        } elseif (strpos($query, 'UPDATE {sessions}') === 0) {
            $key = $args[4];
            if (isset(self::$sessions[$key]) && self::$sessions[$key]['user_agent'] === $args[5]) {
                self::$sessions[$key] = array_replace(self::$sessions[$key], array(
                    'user_id'=>$args[0], 'session'=>$args[1], 'timestamp'=>$args[2], 'hostname'=>$args[3]));
            }
        } elseif ($query === "DELETE FROM {sessions} WHERE session_id='%s' AND user_agent='%s'") {
            if (isset(self::$sessions[$args[0]]) && self::$sessions[$args[0]]['user_agent'] === $args[1]) {
                unset(self::$sessions[$args[0]]);
            }
        } elseif ($query === 'DELETE FROM {sessions} WHERE timestamp<%d') {
            foreach (self::$sessions as $key=>$row) {
                if ($row['timestamp'] < $args[0]) { unset(self::$sessions[$key]); self::$affected++; }
            }
        } elseif (strpos($query, 'INSERT INTO {sessions_hash}') === 0) {
            self::$hashes[self::$nextHash++] = $args;
        } elseif ($query === 'DELETE FROM {sessions_hash} WHERE id=%d') {
            unset(self::$hashes[$args[0]]);
        } elseif ($query === 'DELETE FROM {sessions_hash} WHERE created<%d') {
            foreach (self::$hashes as $id=>$row) {
                if ($row[1] < $args[0]) { unset(self::$hashes[$id]); }
            }
        } elseif (strpos($query, 'SELECT * FROM {users} u WHERE') === 0) {
            foreach (self::$users as $user) {
                if ($user['act'] && $user['name'] === $args[0] && $user['password'] === $args[1]) {
                    return array((object) $user);
                }
            }
            return array();
        } elseif (strpos($query, 'DELETE FROM {log}') === 0 || strpos($query, 'SELECT `count` FROM {log}') === 0 ||
            strpos($query, 'INSERT INTO {log}') === 0 || strpos($query, 'UPDATE {log}') === 0) {
            return array();
        } else {
            throw new RuntimeException('Unexpected fixture mutation: '.$query);
        }
        return true;
    }
    public static function num_rows($result) { return count($result); }
    public static function fetch_object($result) { return reset($result); }
    public static function free_result($result) {}
    public static function affected_rows() { return self::$affected; }
    public static function query_fetch_all($query, ...$args)
    {
        if (strpos($query, 'SELECT rewrite, perm, type FROM {users_role_perm}') === 0) {
            return $args[0] === 1 ? array(array('rewrite'=>'all','perm'=>'all','type'=>'admin'))
                : array(array('rewrite'=>'profile','perm'=>'view','type'=>'site'));
        }
        if (strpos($query, 'FROM {languages}') !== false) {
            self::$languageReads++;
            return array(array('id'=>1,'base_site'=>1,'base_admin'=>1));
        }
        throw new RuntimeException('Unexpected fixture list query');
    }
}
require __DIR__.'/../includes/core.php';
class NwdSessionCms extends Core
{
    public $_users;
    public $_session;
    public $redirectTo;
    public function configmodules($name, $module_name = '', $site_id = false, $lang_id = false, $value = false) { return false; }
    public function _($message, ...$args) { return $message; }
    public function redirect($url = '', $http_response_code = 302) { $this->redirectTo=$url; }
}
$checks = 0;
function verify($condition, $message)
{
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
require __DIR__.'/../includes/session.php';
require __DIR__.'/../modules/users/users.inc.php';
require __DIR__.'/../modules/languages/languages.inc.php';

putenv('HTTP_HOST=localhost');
putenv('HTTP_USER_AGENT=NWD-offline-probe');
putenv('REMOTE_ADDR=127.0.0.1');
$_GET = $_POST = $_REQUEST = $_COOKIE = array();
$_SERVER['HTTPS'] = 'on';
$fixtureCore = new NwdSessionCms();
verify(!function_exists('encrypt'), 'No synthetic global password function');
DB::$users = array(
    42=>array('id'=>42,'role_id'=>1,'name'=>'fixture-admin','password'=>$fixtureCore->encrypt('fixture-password'),'act'=>1),
    43=>array('id'=>43,'role_id'=>2,'name'=>'fixture-user','password'=>$fixtureCore->encrypt('fixture-second'),'act'=>1)
);
function startFixture($id = '', array $post = array())
{
    $_POST = $_REQUEST = $post;
    $_COOKIE = $id === '' ? array() : array('SESS'.md5('localhost'.REVATIVE_PATH)=>$id);
    session_id($id);
    $cms = new NwdSessionCms();
    $cms->_users = new Users_inc($cms);
    $cms->_session = new Session($cms);
    Dev::$shutdown = array();
    $cms->_session->init();
    return $cms;
}
function closeFixture()
{
    verify(session_write_close(), 'Native session close failed');
}

$cms = startFixture();
$s = $cms->_session;
verify($s instanceof SessionHandlerInterface && $s instanceof SessionUpdateTimestampHandlerInterface, 'Native strict-mode interface');
verify($s->prepare() === null && $s->prepare('test') === 'test','Legacy prepare contract');
verify(session_status() === PHP_SESSION_ACTIVE && $s->id !== '', 'Session starts');
$p = session_get_cookie_params();
verify(ini_get('session.use_strict_mode') === '1' && ini_get('session.use_cookies') === '1' &&
    ini_get('session.use_only_cookies') === '1' && ini_get('session.use_trans_sid') === '0','Strict cookie-only policy');
verify($p['secure'] && $p['httponly'] && $p['samesite'] === 'Lax' && $p['domain'] === '', 'Production cookie flags');
verify(Dev::$shutdown === array('session_write_close'), 'Legacy shutdown registration');
$guest = $s->id;
closeFixture();
verify(isset(DB::$sessions[$guest]) && DB::$sessions[$guest]['user_id'] === 0 && DB::$sessions[$guest]['session'] === '', 'Empty guest row preserved');

$cms = startFixture($guest);
verify($cms->_session->id === $guest && $cms->_users->id === 0,'Empty guest cookie resumes');
$_SESSION['probe'] = 'example';
closeFixture();
$cms = startFixture($guest,array('action'=>'auth','not_my_computer'=>'1'));
verify(session_get_cookie_params()['lifetime'] === 0 && $_SESSION['probe'] === 'example','Session-only login and guest payload');
$bad = $cms->_users->auth(array('name'=>'fixture-admin','pass'=>'wrong','is_admin'=>1));
verify(!$bad['result'] && $cms->_session->id === $guest && $cms->_users->id === 0,'Wrong password never rotates or authenticates');
verify($cms->_users->auth_api('fixture-admin','wrong') === 'wrong_login_or_pass' &&
    $cms->_users->auth_api('fixture-admin','fixture-password') === 42 &&
    $cms->_session->id === $guest && $cms->_users->id === 0,'API verifies real core password without changing identity');
$malformed = $cms->_users->auth(array('name'=>array('fixture-admin'),'pass'=>'fixture-password'));
verify(!$malformed['result'] && $cms->_session->id === $guest && $cms->_users->id === 0,'Array credential rejected without rotation');
$ok = $cms->_users->auth(array('name'=>'fixture-admin','pass'=>'fixture-password','is_admin'=>1));
$admin = $cms->_session->id;
verify($ok['result'] && $ok['redirect'] === BASE_PATH.ADMIN_FOLDER.'/' && $admin !== $guest && $admin === session_id(),'Password login rotates actual ID');
verify(!isset(DB::$sessions[$guest]) && $_SESSION['probe'] === 'example','Old ID deleted, guest payload survives');
verify($cms->_users->id === 42 && $cms->_users->admin && $cms->_users->roles('edit','users') &&
    Dev::$shutdown === array('session_write_close'),'Admin identity installed after rotation');
closeFixture();
verify(DB::$sessions[$admin]['user_id'] === 42,'User ID persists through native lazy-write');
$cms = startFixture($guest);
verify($cms->_session->id !== $guest && !$cms->_users->id,'Revoked ID replaced, not authenticated');
closeFixture();
$cms = startFixture($admin);
verify($cms->_session->id === $admin && $cms->_users->id === 42 &&
    $_SESSION['probe'] === 'example','Valid authenticated cookie resumes without rotation');

// Do not accept another user agent, delete its row, or write privileged data.
closeFixture();
$original = DB::$sessions[$admin];
putenv('HTTP_USER_AGENT=NWD-other-browser');
$cms = startFixture($admin);
verify($cms->_session->id !== $admin && $cms->_users->id === 0,'Different UA receives a fresh anonymous ID');
closeFixture();
verify(DB::$sessions[$admin] === $original,'UA mismatch does not overwrite the legitimate session');
putenv('HTTP_USER_AGENT=NWD-offline-probe');

// Direct verified transitions share the same rotation boundary; account
// switching must not retain old permissions or account-private session data.
$cms = startFixture($admin,array('action'=>'auth'));
verify(session_get_cookie_params()['lifetime'] === 1209600,'Remember-me cookie duration preserved');
$cms->_users->set((object) DB::$users[43]);
$second = $cms->_session->id;
verify($second !== $admin && !isset(DB::$sessions[$admin]) && $_SESSION === array() &&
    $cms->_users->id === 43 && !$cms->_users->admin && !$cms->_users->roles('edit','users') &&
    $cms->_users->roles('view','profile',array(),'site'),'Account switch rotates and clears private data and rights');
closeFixture();
$cms = startFixture($second);
verify($cms->_users->id === 43,'Direct login persisted');
$_GET['rewrite'] = 'logout';
verify($cms->_users->logout() && $cms->redirectTo === BASE_PATH && session_status() !== PHP_SESSION_ACTIVE &&
    $cms->_users->id === 0 && $cms->_users->role_id === 0 && !$cms->_users->roles('view','profile',array(),'site') &&
    $_SESSION === array() && !isset(DB::$sessions[$second]),'Logout destroys native session and authorization');
$cms = startFixture($second);
verify($cms->_session->id !== $second && !$cms->_users->id,'Logged-out ID cannot be replayed');
closeFixture();

$unissued = str_repeat('a',32);
$cms = startFixture($unissued);
verify($cms->_session->id !== $unissued && !$cms->_users->id,'Strict handler rejects unissued ID');
$valid = $cms->_session->id;
closeFixture();
DB::$sessions[$valid]['timestamp'] = time()-Session::RETENTION_SECONDS-5;
$cms = startFixture($valid);
verify($cms->_session->id !== $valid && !$cms->_users->id,'Expired ID rejected before probabilistic GC');
$old = $cms->_session->id;
closeFixture();
$before = time();
verify($cms->_session->gc(60) >= 1 && !isset(DB::$sessions[$valid]),'GC removes expired rows');
$gc = end(DB::$queries);
verify($gc[0] === 'DELETE FROM {sessions} WHERE timestamp<%d' &&
    $gc[1][0] >= $before-604800 && $gc[1][0] <= time()-604800,'Seven-day retention unchanged');
$cms = startFixture($old);
$cms->_users->set((object) DB::$users[42]);
$race = $cms->_session->id;
closeFixture();
$cms = startFixture($race);
verify($cms->_users->id === 42,'Race fixture authorized');
unset(DB::$sessions[$race]); // Simulate concurrent logout after validated read.
closeFixture();
verify(!isset(DB::$sessions[$race]),'Late write cannot resurrect a revoked ID');

// Even empty guest sessions with oversized browser headers fit VARCHAR(255).
putenv('HTTP_USER_AGENT='.str_repeat('fixture-browser',40));
$cms = startFixture();
$longAgentId = $cms->_session->id;
closeFixture();
verify(strlen(DB::$sessions[$longAgentId]['user_agent']) <= 255,'Long UA bounded before DB insert');
$cms = startFixture($longAgentId);
verify($cms->_session->id === $longAgentId,'Bounded UA remains stable across requests');
closeFixture();
putenv('HTTP_USER_AGENT=NWD-offline-probe');

// Local plain HTTP remains usable; a disabled account cannot recover privileges.
$_SERVER['HTTPS'] = 'off';
$cms = startFixture('',array('action'=>'auth','not_my_computer'=>'1'));
verify(!session_get_cookie_params()['secure'],'Local HTTP cookie is not Secure');
$cms->_users->set((object) DB::$users[42]);
$disabled = $cms->_session->id;
$_SESSION['private'] = 'old';
closeFixture();
DB::$users[42]['act'] = 0;
$cms = startFixture($disabled);
verify(!$cms->_users->id && !isset($_SESSION['private']),'Disabled account data is not restored to a guest');
closeFixture();
verify(DB::$sessions[$disabled]['user_id'] === 0,'Disabled identity cannot be revived by a later write');
verify($cms->_session->destroy() && !isset(DB::$sessions[$disabled]),'Legacy explicit destruction after close');
try {
    $cms->_users->set((object) DB::$users[43]);
    throw new LogicException('Expected login rotation failure');
} catch (RuntimeException $error) {
    verify($error->getMessage() === 'CMS session not active at login' && !$cms->_users->id,
        'Failed rotation cannot install new identity');
}


$languages = new Languages_inc($cms);
$list = $languages->all;
verify($languages->site === 1 && $languages->admin === 1,'Lazy base language lookup');
$list[0]['page_act'] = 1;
$languages->set_page_languages($list);
verify($languages->all === $list && DB::$languageReads === 1,'Page language cache');
// Shop category rendering only reads the overloaded language list. PHP must
// never attempt to obtain a reference to the by-value magic getter.
$shopModelSource = file_get_contents(__DIR__.'/../modules/shop/shop.model.php');
verify($shopModelSource !== false &&
    preg_match('~foreach\s*\(\s*\$this->diafan->_languages->all\s+as\s+&~', $shopModelSource) === 0,
    'Shop category language loops do not use references');
$category = array('act1'=>1);
$categoryVisibility = array();
foreach ($languages->all as $language) {
    $key = 'act'.$language['id'];
    if (!empty($category[$key])) { $categoryVisibility[$key] = $category[$key]; }
}
verify($categoryVisibility === array('act1'=>1) && $languages->all === $list,
    'Shop category visibility reads magic language list without mutation');

// Exercise the real administrator dispatcher and real Users_inc hash
// validation with a disposable DB. The vendor provider was never loaded;
// no network, encoded callbacks, or live CMS configuration are used.
class Theme_admin extends Diafan {}
class Custom
{
    public static function exists($path) { return $path === 'modules/update/admin/update.admin.action.php'; }
    public static function inc($path)
    {
        if (!self::exists($path)) { throw new RuntimeException('Unexpected fixture include'); }
        require_once __DIR__.'/../'.$path;
    }
}
require __DIR__.'/../adm/includes/action.php';
class NwdAdminResponse extends RuntimeException
{
    public $response;
    public function __construct($response) { parent::__construct('Fixture response'); $this->response = $response; }
}
class NwdAdminRouter extends Action_admin
{
    protected function end() { throw new NwdAdminResponse($this->result); }
}
function updateActionFixture($sessionId, $action, $hash)
{
    $post = array('module'=>'update', 'action'=>$action);
    if ($hash !== null) { $post['check_hash_user'] = $hash; }
    $cms = startFixture($sessionId, $post);
    verify($cms->_users->id === 42 && $cms->_users->admin, 'Fixture admin identity persists');
    try {
        $router = new NwdAdminRouter($cms);
        $router->init();
        throw new LogicException('Expected admin response');
    } catch (NwdAdminResponse $result) {
        $response = $result->response;
    }
    // Real delete_session_hash callback, with the same ordering as Dev.
    foreach (array_reverse(Dev::$shutdown) as $callback) {
        if (is_array($callback)) { call_user_func($callback[0], $callback[1]); }
    }
    closeFixture();
    return $response;
}
DB::$users[42]['act'] = 1;
$cms = startFixture();
verify($cms->_users->auth(array('name'=>'fixture-admin','pass'=>'fixture-password','is_admin'=>1))['result'], 'Update fixture logs in normally');
$updateSession = $cms->_session->id;
$token = $cms->_users->get_hash();
verify(strlen($token) === 32, 'Original admin page token');
closeFixture();
verify(!function_exists('sgi'), 'Vendor lookup unavailable in isolated fixture');
foreach (array('count', 'update') as $action) {
    $missing = updateActionFixture($updateSession, $action, null);
    verify(($missing['errors'][0] ?? null) === 'ERROR_HASH' && !isset($missing['hash']), 'Missing hash rejected: '.$action);
    $bad = updateActionFixture($updateSession, $action, str_repeat('z',32));
    verify(($bad['errors'][0] ?? null) === 'ERROR_HASH' && !isset($bad['hash']), 'Invalid hash rejected: '.$action);
    $response = updateActionFixture($updateSession, $action, $token);
    verify(($response['result'] ?? null) === 'error' &&
        strpos($response['messages'] ?? '', 'Проверка обновлений CMS недоступна') !== false &&
        !isset($response['rows']) && !isset($response['redirect']) && !isset($response['data']),
        'Explicit unavailable status, not false no-updates or redirect: '.$action);
    verify(isset($response['hash']) && strlen($response['hash']) === 32 && $response['hash'] !== $token,
        'Normal dispatcher issues replacement hash: '.$action);
    $replay = updateActionFixture($updateSession, $action, $token);
    verify(($replay['errors'][0] ?? null) === 'ERROR_HASH' && !isset($replay['hash']), 'Consumed hash remains rejected: '.$action);
    $token = $response['hash'];
}
restore_error_handler();
echo "CMS_SESSION_SECURITY_OK=".$checks.PHP_EOL;
echo "CMS_SESSION_RUNTIME_OK\n";
