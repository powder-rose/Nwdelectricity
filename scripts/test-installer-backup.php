<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/installer-backup.php';

// Files and CLI stubs are disposable; no application configuration or SQL.
$fixture = sys_get_temp_dir().'/nwd-installer-backup-'.bin2hex(random_bytes(12));
if (!mkdir($fixture, 0700)) { throw new RuntimeException('Cannot create backup fixture'); }
$canonical = realpath($fixture);
if ($canonical === false) { rmdir($fixture); throw new RuntimeException('Cannot resolve backup fixture'); }
$fixture = $canonical;
$site = $fixture.'/site';
$private = $fixture.'/private';
$checks = 0;

function backupCheck($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}

function backupRejected(callable $work, $expected) {
    try { $work(); }
    catch (RuntimeException $error) { return strpos($error->getMessage(), $expected) !== false; }
    return false;
}

function backupFixtureWrite($file, $bytes) {
    if (!is_dir(dirname($file)) && !mkdir(dirname($file),0700,true)) {
        throw new RuntimeException('Cannot create fixture directory');
    }
    if (file_put_contents($file,$bytes)!==strlen($bytes)) {
        throw new RuntimeException('Cannot write fixture file');
    }
}

function backupNoTemps($dir) {
    return glob($dir.'/.nwd-rollback-*.tmp') === array();
}

function backupCliRun(array $cmd) {
    // The string form also works on PHP 7.3.
    $process = proc_open(implode(' ', array_map('escapeshellarg',$cmd)),
        array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')), $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Cannot start fixture CLI'); }
    fclose($pipes[0]);
    $stdout=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr=stream_get_contents($pipes[2]); fclose($pipes[2]);
    return array(proc_close($process),$stdout,$stderr);
}

function backupCliBase() {
    $cmd = array(
        PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
        '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,mysqli_connect,mysqli_real_connect',
        '-d', 'disable_classes=mysqli'
    );
    // JSON was an optional shared extension on PHP 7.3. On PHP 8 it is
    // built in. Keep -n (no application php.ini), load only JSON if needed.
    $probe = array('-r', 'echo extension_loaded("json") && defined("JSON_THROW_ON_ERROR") ? "JSON_OK" : "JSON_MISSING";');
    list($status,$stdout,$stderr)=backupCliRun(array_merge($cmd,$probe));
    if ($status===0 && $stdout==='JSON_MISSING' && $stderr==='') {
        $cmd=array_merge($cmd,array('-d','extension_dir='.ini_get('extension_dir'),'-d','extension=json'));
        list($status,$stdout,$stderr)=backupCliRun(array_merge($cmd,$probe));
    }
    backupCheck($status===0 && $stdout==='JSON_OK' && $stderr==='',
        'Fixture PHP JSON unavailable: exit='.$status.' stdout='.substr($stdout,0,500).' stderr='.substr($stderr,0,500));
    return $cmd;
}

function backupCliReject($site, $feature, $badBackup, array $base) {
    $trace = $site.'/transaction.trace';
    backupFixtureWrite($trace,'');
    $cmd = array_merge($base,array(
        __DIR__.'/install-'.$feature.'.php', '--root='.$site, '--rollback='.$badBackup
    ));
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    $prefix=strtoupper(str_replace('-','_',$feature));
    backupCheck($status===1 && $stdout==='' &&
        strpos($stderr,$prefix.'_FAILED=Invalid rollback record STAGE=')===0,
        'Installer must reject an unrelated rollback record: '.$feature.
        ' exit='.$status.' stdout='.substr($stdout,0,500).' stderr='.substr($stderr,0,500));
    backupCheck(file_get_contents($trace)==="BEGIN\nROLLBACK\n",
        'Transaction was not rolled back without commit: '.$feature);
    backupCheck(is_file($site.'/cache/preserve.php'), 'Rejected restore must not clear caches');
}

try {
    if (!mkdir($site,0700) || !mkdir($private,0700)) {
        throw new RuntimeException('Cannot initialize fixture directories');
    }
    $site=realpath($site);
    $private=realpath($private);
    if ($site===false || $private===false) { throw new RuntimeException('Cannot resolve fixture paths'); }

    $record=array('path'=>'services/fixture','id'=>42,'created'=>false,
        'before'=>array('text'=>'Резервная копия','url'=>'/services/fixture/'),
        'after'=>str_repeat('a',64));
    $target=$private.'/database.json';
    $old=umask(0000);
    try {
        nwdInstallerWriteBackup($target,$site,$record,'path','services/fixture');
        backupCheck(umask()===0000,'umask restored after write');
    } finally { umask($old); }
    $expected=json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    backupCheck(file_get_contents($target)===$expected,'service JSON format preserved');
    backupCheck(nwdInstallerReadBackup($target,$site,'path','services/fixture')===$record,'record round trip');
    if (DIRECTORY_SEPARATOR!=='\\') {
        clearstatcache(true,$target);
        backupCheck((fileperms($target)&0777)===0600,'new file permissions 0600');
    }
    backupCheck(backupNoTemps($private),'successful publish leaves no staging file');

    $different=$record; $different['id']=43;
    backupCheck(backupRejected(function() use($target,$site,$different) {
        nwdInstallerWriteBackup($target,$site,$different,'path','services/fixture');
    },'already exists'),'cannot replace existing backup');
    backupCheck(file_get_contents($target)===$expected && backupNoTemps($private),'existing backup preserved');

    $library=array('feature'=>'document-library','created'=>true,'id'=>'7',
        'after'=>array('site'=>array('canonical'=>'biblioteka/')),'metadata_before'=>null,'language'=>1);
    $libraryFile=$private.'/library.json';
    nwdInstallerWriteBackup($libraryFile,$site,$library,'feature','document-library',JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    backupCheck(file_get_contents($libraryFile)===json_encode($library,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'library compact JSON preserved');
    backupCheck(nwdInstallerReadBackup($libraryFile,$site,'feature','document-library')===$library,'library record round trip');

    // Existing backups created by the original installer can still be read.
    $legacy=$private.'/legacy.json';
    backupFixtureWrite($legacy,$expected);
    backupCheck(nwdInstallerReadBackup($legacy,$site,'path','services/fixture')===$record,'legacy backup readable');
    backupCheck(backupRejected(function() use($target,$site) {
        nwdInstallerReadBackup($target,$site,'path','services/another');
    },'Invalid rollback record'),'wrong page rejected');
    backupCheck(backupRejected(function() use($libraryFile,$site) {
        nwdInstallerReadBackup($libraryFile,$site,'path','services/fixture');
    },'Invalid rollback record'),'wrong record type rejected');
    $invalid=$private.'/invalid.json';
    foreach (array('', '{', 'false', 'null', '[]', '{}',
        '{"path":"services/fixture"}',
        '{"path":"services/fixture","id":0,"created":false}',
        '{"path":"services/fixture","id":"92233720368547758080","created":false}',
        '{"path":"services/fixture","id":1,"created":"false"}') as $bad) {
        backupFixtureWrite($invalid,$bad);
        backupCheck(backupRejected(function() use($invalid,$site) {
            nwdInstallerReadBackup($invalid,$site,'path','services/fixture');
        },'Invalid rollback record'),'malformed or incomplete record rejected');
    }
    backupCheck(backupRejected(function() use($private,$site) {
        nwdInstallerReadBackup($private.'/missing.json',$site,'path','services/fixture');
    },'not found'),'missing rollback rejected');
    backupCheck(backupRejected(function() use($private,$site) {
        nwdInstallerReadBackup($private,$site,'path','services/fixture');
    },'not found'),'directory is not a rollback record');

    $public=$site.'/public.json';
    backupFixtureWrite($public,$expected);
    backupCheck(backupRejected(function() use($public,$site) {
        nwdInstallerReadBackup($public,$site,'path','services/fixture');
    },'outside the document root'),'public read rejected');
    backupCheck(backupRejected(function() use($site,$record) {
        nwdInstallerWriteBackup($site.'/new.json',$site,$record,'path','services/fixture');
    },'outside the document root'),'public write rejected');
    backupCheck(!file_exists($site.'/new.json') && file_get_contents($public)===$expected,'public files untouched');
    backupCheck(backupRejected(function() use($private,$site,$record) {
        nwdInstallerWriteBackup($private.'/missing/new.json',$site,$record,'path','services/fixture');
    },'outside the document root'),'missing directory rejected');

    $badUtf8=$record; $badUtf8['before']['text']="\xC3\x28";
    backupCheck(backupRejected(function() use($private,$site,$badUtf8) {
        nwdInstallerWriteBackup($private.'/encoding-failed.json',$site,$badUtf8,'path','services/fixture');
    },'Cannot encode rollback record'),'encoding error fails before publication');
    backupCheck(!file_exists($private.'/encoding-failed.json') && backupNoTemps($private),'no partial backup after encoding error');
    backupCheck(backupRejected(function() use($private,$site,$record) {
        nwdInstallerWriteBackup($private.'/wrong-identity.json',$site,$record,'path','services/another');
    },'Invalid rollback record'),'wrong record identity rejected on write');
    backupCheck(!file_exists($private.'/wrong-identity.json'),'no invalid backup published');

    if (DIRECTORY_SEPARATOR!=='\\') {
        // Linux is the target of the Docker/CI and Beget PHP runtimes.
        backupCheck(symlink($target,$private.'/file-link.json'),'backup symlink fixture');
        backupCheck(symlink($site,$private.'/public-alias'),'public directory alias fixture');
        backupCheck(backupRejected(function() use($private,$site) {
            nwdInstallerReadBackup($private.'/file-link.json',$site,'path','services/fixture');
        },'outside the document root'),'backup link rejected for read');
        backupCheck(backupRejected(function() use($private,$site,$record) {
            nwdInstallerWriteBackup($private.'/file-link.json',$site,$record,'path','services/fixture');
        },'outside the document root'),'backup link rejected for write');
        backupCheck(backupRejected(function() use($private,$site,$record) {
            nwdInstallerWriteBackup($private.'/public-alias/new.json',$site,$record,'path','services/fixture');
        },'outside the document root'),'public alias rejected');
        backupCheck(file_get_contents($target)===$expected && !file_exists($site.'/new.json'),'linked paths untouched');

        // Linux /tmp has a 255-byte component limit: this fails after the
        // staging file is fully written, exercising publish-failure cleanup.
        $tooLong=$private.'/'.str_repeat('x',300);
        $old=umask(0022);
        try {
            backupCheck(backupRejected(function() use($tooLong,$site,$record) {
                nwdInstallerWriteBackup($tooLong,$site,$record,'path','services/fixture');
            },'Cannot publish rollback record exclusively'),'publication failure rejected');
            backupCheck(umask()===0022,'umask restored after failed publication');
        } finally { umask($old); }
        backupCheck(backupNoTemps($private),'failed publication removes staging file');
        backupCheck(file_get_contents($target)===$expected,'failed publication preserves original backup');
    }

    // Exercise every migrated CLI --rollback branch with a fake DB. Native
    // additive pages need the same read-only form checks before their transaction.
    // The stub rejects all other queries and records any attempted commit.
    backupFixtureWrite($site.'/config.php','<?php // inert fixture');
    backupFixtureWrite($site.'/custom/energo/themes/document_library.php','<?php // inert fixture');
    backupFixtureWrite($site.'/cache/preserve.php','fixture');
    backupFixtureWrite($site.'/redaktsiya/lib/db.php', <<<'STUB'
<?php
define('DB_PREFIX','fixture_');
class NwdBackupFixtureResult { function free() {} }
class NwdBackupFixtureDb {
    public $begun=false;
    function trace($message) { file_put_contents(ABSOLUTE_PATH.'transaction.trace',$message."\n",FILE_APPEND); }
    function begin_transaction() { $this->begun=true; $this->trace('BEGIN'); return true; }
    function rollback() {
        $this->trace('ROLLBACK');
        if (is_file(ABSOLUTE_PATH.'fail-rollback')) { return false; }
        $this->begun=false;
        return true;
    }
    function commit() {
        $this->trace('COMMIT');
        if (!is_file(ABSOLUTE_PATH.'allow-commit')) { throw new RuntimeException('Unexpected fixture commit'); }
        $this->begun=false;
        return true;
    }
    function query($sql) {
        if ($this->begun || strpos($sql,'SELECT ')!==0 || substr($sql,-8)!==' LIMIT 0') {
            throw new RuntimeException('Unexpected fixture query');
        }
        return new NwdBackupFixtureResult();
    }
}
function panelDb() { static $db; if (!$db) { $db=new NwdBackupFixtureDb(); } return $db; }
function panelLanguage() {
    if (is_file(ABSOLUTE_PATH.'fail-language')) { throw new RuntimeException('Fixture language unavailable'); }
    return 1;
}
function panelTable($name) { return 'fixture_'.$name; }
function panelRow($sql,$args=array()) {
    if (panelDb()->begun || $sql!=="SELECT id FROM fixture_site WHERE id=27 AND module_name='feedback' AND trash='0'") {
        throw new RuntimeException('Unexpected fixture row');
    }
    return array('id'=>27);
}
function panelRows($sql,$args=array()) {
    if (panelDb()->begun || $sql!=="SELECT type FROM fixture_feedback_param WHERE site_id=27 AND trash='0'") {
        throw new RuntimeException('Unexpected fixture rows');
    }
    return array_map(function($type){return array('type'=>$type);},array('text','phone','email','textarea'));
}
function panelQuery() { throw new RuntimeException('Unexpected fixture SQL mutation'); }
STUB
    );
    // A valid JSON object, but neither a supported page path nor the library
    // feature; consolidation is deliberately unusable if reached prematurely.
    $wrong=$private.'/wrong.json';
    backupFixtureWrite($wrong,json_encode(array('path'=>'services/not-the-target','feature'=>'unrelated',
        'created'=>true,'id'=>1,'consolidation'=>'must not run')));
    $installers=array('avr','breakers','cablefault','cables','commissioning','continuity','grounding',
        'insulation','laboratory','library','lightning','phase-neutral','phasing','power-tools',
        'rcd','relay','tehotchet','thermal');
    $cliBase=backupCliBase();
    foreach ($installers as $name) {
        backupCliReject($site,$name,$wrong,$cliBase);
    }
    // Bootstrap must fail before loading a database adapter for an invalid root.
    $missing=$fixture.'/missing-root';
    $cmd=array_merge($cliBase,array(__DIR__.'/install-avr.php','--root='.$missing,'--rollback='.$wrong));
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    backupCheck($status===1 && $stdout==='' && $stderr==="AVR_FAILED=Site config not found\n",
        'Missing root preserves the CLI failure contract');
    $incomplete=$fixture.'/incomplete-site';
    backupFixtureWrite($incomplete.'/config.php','<?php // inert fixture');
    $cmd=array_merge($cliBase,array(__DIR__.'/install-avr.php','--root='.$incomplete,'--rollback='.$wrong));
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    backupCheck($status===1 && $stdout==='' && $stderr==="AVR_FAILED=Site database adapter not found\n",
        'Missing adapter is rejected before use');

    // The common lifecycle must not rollback a transaction that never began.
    $trace=$site.'/transaction.trace';
    backupFixtureWrite($trace,'');
    backupFixtureWrite($site.'/fail-language','fixture');
    $cmd=array_merge($cliBase,array(__DIR__.'/install-avr.php','--root='.$site,'--rollback='.$wrong));
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    backupCheck($status===1 && $stdout==='' && $stderr==="AVR_FAILED=Fixture language unavailable STAGE=initialization\n",
        'Connection/setup failure preserves the original message');
    backupCheck(file_get_contents($trace)==='', 'No rollback before successful begin');
    unlink($site.'/fail-language');

    // A failed rollback is visible without masking the original failure.
    backupFixtureWrite($site.'/fail-rollback','fixture');
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    backupCheck($status===1 && $stdout==='' &&
        $stderr==="AVR_FAILED=Invalid rollback record STAGE=initialization\nINSTALLER_TRANSACTION_ROLLBACK_FAILED=1\n",
        'Rollback failure preserves primary error and reports cleanup failure');
    backupCheck(file_get_contents($trace)==="BEGIN\nROLLBACK\n",'Failed cleanup is attempted only once');
    unlink($site.'/fail-rollback');

    // The library has a valid no-op rollback record for an unchanged page.
    // This exercises its commit, cache and CLI success path without any SQL.
    $valid=$private.'/library-noop.json';
    backupFixtureWrite($valid,json_encode(array('feature'=>'document-library','id'=>1,
        'created'=>false,'metadata_before'=>null)));
    backupFixtureWrite($site.'/allow-commit','fixture');
    backupFixtureWrite($trace,'');
    backupFixtureWrite($site.'/index.html','homepage fixture');
    $cmd=array_merge($cliBase,array(__DIR__.'/install-library.php','--root='.$site,'--rollback='.$valid));
    list($status,$stdout,$stderr)=backupCliRun($cmd);
    backupCheck($status===0 && $stdout==="LIBRARY_ROLLBACK_OK\n" && $stderr==='',
        'Valid library rollback preserves CLI success contract');
    backupCheck(file_get_contents($trace)==="BEGIN\nCOMMIT\n",'Successful restore commits without rollback');
    backupCheck(!file_exists($site.'/cache/preserve.php') && !file_exists($site.'/index.html'),
        'Library cache and homepage clear after commit');
    backupCheck(is_file($valid),'Valid rollback record retained');

    echo 'INSTALLER_BACKUP_CLI_OK='.count($installers).PHP_EOL;
    echo 'INSTALLER_BACKUP_OK='.$checks.PHP_EOL;
} finally {
    $items=new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach($items as $item) {
        if ($item->isLink() || !$item->isDir()) { unlink($item->getPathname()); }
        else { rmdir($item->getPathname()); }
    }
    rmdir($fixture);
}
