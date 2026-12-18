<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/installer-runtime.php';

$checks = 0;
function runtimeCheck($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}

function runtimeThrows(callable $work, $message) {
    try { $work(); }
    catch (Throwable $error) { return $error->getMessage() === $message; }
    return false;
}

class NwdRuntimeFixtureDb {
    public $trace = array();
    public $failure = array();

    private function call($operation) {
        $this->trace[] = $operation;
        $mode = $this->failure[$operation] ?? '';
        if ($mode === 'throw') { throw new RuntimeException('Fixture '.$operation.' failure'); }
        return $mode !== 'false';
    }

    function begin_transaction() { return $this->call('BEGIN'); }
    function commit() { return $this->call('COMMIT'); }
    function rollback() { return $this->call('ROLLBACK'); }
}

// No transaction exists before begin; no cleanup query is allowed.
$db = new NwdRuntimeFixtureDb();
$tx = new NwdInstallerTransaction();
runtimeCheck($tx->abort() && $db->trace === array(), 'Idle abort is a no-op');
runtimeCheck(runtimeThrows(function() use ($tx) { $tx->commit(); },
    'No active installer transaction'), 'Commit without begin rejected');
runtimeCheck(runtimeThrows(function() use ($tx) { $tx->rollback(); },
    'No active installer transaction'), 'Rollback without begin rejected');

// Successful commit followed by a cache failure: no rollback after commit.
$tx->begin($db);
runtimeCheck(runtimeThrows(function() use ($tx,$db) { $tx->begin($db); },
    'Installer transaction already used'), 'Nested begin rejected');
$tx->commit();
runtimeCheck($tx->abort() && $db->trace === array('BEGIN','COMMIT'),
    'Cleanup after successful commit never issues rollback');
runtimeCheck(runtimeThrows(function() use ($tx) { $tx->rollback(); },
    'No active installer transaction'), 'Committed transaction cannot be rolled back');
runtimeCheck(runtimeThrows(function() use ($tx,$db) { $tx->begin($db); },
    'Installer transaction already used'), 'Completed context is single-use');

// Check-only mode rolls back and reports success exactly once.
$db = new NwdRuntimeFixtureDb();
$tx = new NwdInstallerTransaction();
$tx->begin($db);
$tx->rollback();
runtimeCheck($tx->abort() && $db->trace === array('BEGIN','ROLLBACK'),
    'Successful preflight rolls back exactly once');

// Errors before begin completed, including a false driver result.
foreach (array('false','throw') as $mode) {
    $db = new NwdRuntimeFixtureDb();
    $db->failure['BEGIN'] = $mode;
    $tx = new NwdInstallerTransaction();
    runtimeCheck(runtimeThrows(function() use ($tx,$db) { $tx->begin($db); },
        $mode === 'false' ? 'Cannot begin installer transaction' : 'Fixture BEGIN failure'),
        'Begin failure propagates');
    runtimeCheck($tx->abort() && $db->trace === array('BEGIN'), 'Failed begin does not issue rollback');
}

// An error during active work aborts once; commit failure also attempts cleanup.
$db = new NwdRuntimeFixtureDb();
$tx = new NwdInstallerTransaction();
$tx->begin($db);
runtimeCheck($tx->abort() && $tx->abort() && $db->trace === array('BEGIN','ROLLBACK'),
    'Normal failure aborts exactly once');
foreach (array('false','throw') as $mode) {
    $db = new NwdRuntimeFixtureDb();
    $db->failure['COMMIT'] = $mode;
    $tx = new NwdInstallerTransaction();
    $tx->begin($db);
    runtimeCheck(runtimeThrows(function() use ($tx) { $tx->commit(); },
        $mode === 'false' ? 'Cannot commit installer transaction' : 'Fixture COMMIT failure'),
        'Failed commit must not become success');
    runtimeCheck($tx->abort() && $db->trace === array('BEGIN','COMMIT','ROLLBACK'),
        'Failed commit attempts rollback once');
}

// A failed explicit check rollback can be retried by the final error path.
$db = new NwdRuntimeFixtureDb();
$db->failure['ROLLBACK'] = 'false';
$tx = new NwdInstallerTransaction();
$tx->begin($db);
runtimeCheck(runtimeThrows(function() use ($tx) { $tx->rollback(); },
    'Cannot roll back installer transaction'), 'False preflight rollback is an error');
$db->failure = array();
runtimeCheck($tx->abort() && $db->trace === array('BEGIN','ROLLBACK','ROLLBACK'),
    'Error handler retries a failed explicit rollback once');

// If the error handler's rollback fails, never mask the original exception.
foreach (array('false','throw') as $mode) {
    $db = new NwdRuntimeFixtureDb();
    $db->failure['ROLLBACK'] = $mode;
    $tx = new NwdInstallerTransaction();
    $tx->begin($db);
    runtimeCheck(!$tx->abort() && !$tx->abort() && $db->trace === array('BEGIN','ROLLBACK'),
        'Cleanup failure is reported without retry loop');
}
runtimeCheck(nwdInstallerFailureMessage(new RuntimeException('Fixture error')) === 'Fixture error',
    'Non-driver error contract preserved');
if (class_exists('mysqli_sql_exception')) {
    runtimeCheck(nwdInstallerFailureMessage(new mysqli_sql_exception('Fixture driver detail',1234)) ===
        'Database operation failed MYSQL_CODE=1234', 'Driver details redacted');
}

// Bootstrap is lazy and binds the real root selected by --root. This fixture
// has no live config and no executable database connection.
$fixture = sys_get_temp_dir().'/nwd-runtime-'.bin2hex(random_bytes(12));
if (!mkdir($fixture,0700)) { throw new RuntimeException('Cannot create runtime fixture'); }
try {
    if (!mkdir($fixture.'/redaktsiya/lib',0700,true)) { throw new RuntimeException('Cannot create adapter directory'); }
    $config = '<?php throw new RuntimeException("Unexpected configuration read");';
    $adapter = '<?php function panelDb() { throw new RuntimeException("Unexpected database connection"); }';
    runtimeCheck(file_put_contents($fixture.'/config.php',$config)===strlen($config), 'Inert config fixture written');
    runtimeCheck(file_put_contents($fixture.'/redaktsiya/lib/db.php',$adapter)===strlen($adapter), 'Inert adapter fixture written');
    $root = nwdInstallerBootstrap($fixture,'FIXTURE');
    runtimeCheck($root===realpath($fixture) && DIAFAN===true && NWD_PANEL===true &&
        ABSOLUTE_PATH===$root.'/' && function_exists('panelDb'), 'Bootstrap sets canonical site context without connection');
} finally {
    foreach (array('/redaktsiya/lib/db.php','/config.php') as $file) {
        if (is_file($fixture.$file)) { unlink($fixture.$file); }
    }
    foreach (array('/redaktsiya/lib','/redaktsiya','') as $dir) {
        if (is_dir($fixture.$dir)) { rmdir($fixture.$dir); }
    }
}
echo 'INSTALLER_RUNTIME_OK='.$checks.PHP_EOL;
