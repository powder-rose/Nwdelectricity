<?php
/** Real MySQL integration for two representative CLI installers. Disposable site and DB only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$host = getenv('NWD_INSTALLER_DB_HOST');
$port = getenv('NWD_INSTALLER_DB_PORT');
$password = getenv('NWD_INSTALLER_DB_PASSWORD');
if (getenv('NWD_INSTALLER_FIXTURE') !== '1' || getenv('NWD_LOCAL') !== '1' ||
    !in_array($host, array('127.0.0.1','installer-db'), true) ||
    !preg_match('/^[1-9][0-9]{0,4}$/D',(string)$port) || (int)$port > 65535 ||
    ($host === 'installer-db' && $port !== '3306') ||
    !preg_match('/^fixture-[a-zA-Z0-9-]{12,64}$/D',(string)$password) ||
    !extension_loaded('mysqli') || !extension_loaded('json') || !extension_loaded('mbstring')) {
    fwrite(STDERR,"INSTALLER_INTEGRATION_REFUSED: use the disposable installer MySQL service.\n");
    exit(2);
}
error_reporting(E_ALL);
set_error_handler(function($severity,$message,$file,$line) {
    if (!(error_reporting() & $severity)) { return false; }
    throw new ErrorException($message,0,$severity,$file,$line);
});
$dsn = 'mysqli'.'://'.'nwd_installer_fixture:'.rawurlencode($password).
    '@'.$host.':'.$port.'/nwd_installer_fixture';
$source = dirname(__DIR__,2);
$fixture = sys_get_temp_dir().'/nwd-installer-integration-'.bin2hex(random_bytes(12));
if (!mkdir($fixture,0700)) { throw new RuntimeException('Cannot initialize installer fixture'); }
$canonical = realpath($fixture);
if ($canonical===false) { rmdir($fixture); throw new RuntimeException('Cannot resolve installer fixture'); }
$fixture = $canonical;
$site = $fixture.'/site';
$private = $fixture.'/private';
$checks = 0;
$step = 'bootstrap';
$passed = false;

function integrationCheck($condition,$message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
function fixtureWrite($path,$value) {
    if (!is_dir(dirname($path)) && !mkdir(dirname($path),0700,true)) {
        throw new RuntimeException('Cannot initialize fixture path');
    }
    if (file_put_contents($path,$value)!==strlen($value)) {
        throw new RuntimeException('Cannot write fixture file');
    }
}
function fixtureRemove($root) {
    if (!is_dir($root)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isLink() || !$file->isDir()) {
            if (!unlink($file->getPathname())) { throw new RuntimeException('Cannot clean fixture file'); }
        } elseif (!rmdir($file->getPathname())) {
            throw new RuntimeException('Cannot clean fixture directory');
        }
    }
    if (!rmdir($root)) { throw new RuntimeException('Cannot clean fixture root'); }
}

// Start actual installer CLI in a clean environment. No project config, mail,
// external APIs or database except the dedicated fixture DSN.
function installation($feature,array $args,$marker,$local=true,$failure=false,$cacheFault=false) {
    global $site,$fixture,$dsn;
    $label = $feature.' '.implode(' ',array_map(function($arg) {
        return explode('=',$arg,2)[0];
    },$args));
    $disabled='mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect';
    // Fault injection is only used on an explicit rollback: unlink is not
    // needed until cache clearing, after the database commit.
    if ($cacheFault) { $disabled.=',unlink'; }
    $command = array_merge(array(PHP_BINARY,'-d','display_errors=stderr','-d','log_errors=0',
        '-d','allow_url_fopen=0','-d','sendmail_path=/bin/false',
        '-d','disable_functions='.$disabled,
        $site.'/scripts/install-'.$feature.'.php','--root='.$site),$args);
    $out = $fixture.'/child.out';
    $err = $fixture.'/child.err';
    $env = array('NWD_LOCAL'=>$local?'1':'0','NWD_INSTALLER_FIXTURE_DSN'=>$dsn,
        'PATH'=>(string)getenv('PATH'),'LANG'=>'C.UTF-8');
    $proc = proc_open(implode(' ',array_map('escapeshellarg',$command)),
        array(0=>array('pipe','r'),1=>array('file',$out,'w'),2=>array('file',$err,'w')),
        $pipes,$site,$env);
    if (!is_resource($proc)) { throw new RuntimeException('Cannot run fixture installer'); }
    fclose($pipes[0]);
    $code = proc_close($proc);
    clearstatcache(true); // The child may have removed files.
    $stdout = file_get_contents($out);
    $stderr = file_get_contents($err);
    $lines = preg_split('/\r?\n/',trim($stdout));
    $ok = $failure ? ($code===1 && strpos($stderr,$marker)!==false) :
        ($code===0 && $stderr==='' && in_array($marker,$lines,true));
    // The subprocess receives only fixture credentials. Do not echo raw
    // stdout/stderr, paths or connection details even on unexpected failures.
    integrationCheck($ok,'Unexpected CLI result: '.$label.' exit='.$code.' expected='.$marker);
    return $stdout;
}

function fixtureSnapshot() {
    $tables=array('languages'=>'id','site'=>'id','rewrite'=>'id','redirect'=>'id',
        'site_parents'=>'element_id,parent_id','map_index'=>'id','feedback_param'=>'id',
        'panel_article'=>'id','nwd_feedback_request'=>'request_id','boykov_lead_outbox'=>'event_id');
    $result=array();
    foreach($tables as $table=>$order) {
        $result[$table]=panelRows('SELECT * FROM '.panelTable($table).' ORDER BY '.$order);
    }
    return $result;
}
function fixtureSite($id) {
    return panelRow('SELECT * FROM '.panelTable('site').' WHERE id=?',array((int)$id));
}
function fixtureCache() {
    global $site;
    fixtureWrite($site.'/cache/preserve.php','generated');
    fixtureWrite($site.'/cache/.htaccess','protected');
    fixtureWrite($site.'/index.html','homepage fixture');
}
function fixtureNoTemps() {
    global $private;
    return glob($private.'/.nwd-rollback-*.tmp')===array();
}
function fixtureRecord($path) {
    return json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
}

try {
    if (!is_string($fixture) || !mkdir($site,0700) || !mkdir($private,0700)) {
        throw new RuntimeException('Cannot create disposable site');
    }
    $paths = json_decode(file_get_contents(__DIR__.'/installer-files.json'),true,512,JSON_THROW_ON_ERROR);
    foreach($paths as $path) {
        if (!is_string($path) || !preg_match('~^(?:scripts|redaktsiya/lib|custom/energo/themes)/[a-zA-Z0-9_/-]+\.php$~D',$path) ||
            strpos($path,'..')!==false || !is_file($source.'/'.$path) || is_link($source.'/'.$path)) {
            throw new RuntimeException('Unsafe fixture file manifest');
        }
        fixtureWrite($site.'/'.$path,file_get_contents($source.'/'.$path));
    }
    // Never open the project's config.php. A fresh config is written only
    // beneath the disposable site and has no hardcoded DB credentials.
    fixtureWrite($site.'/config.php', <<<'CONFIG'
<?php
if (!defined('DIAFAN')) { exit(1); }
define('DB_URL',getenv('NWD_INSTALLER_FIXTURE_DSN'));
define('DB_PREFIX','installer_');
define('CACHE_MEMCACHED',false);
CONFIG
    );
    putenv('NWD_INSTALLER_FIXTURE_DSN='.$dsn);
    define('DIAFAN',true); define('NWD_PANEL',true); define('ABSOLUTE_PATH',$site.'/');
    require_once $site.'/redaktsiya/lib/db.php';
    require_once $site.'/custom/energo/themes/document_library.php';
    $copy = require $site.'/custom/energo/themes/phase_neutral_content.php';
    $route = $copy['path'];
    $db = panelDb();
    $info = panelRow('SELECT DATABASE() AS db, CURRENT_USER() AS account, VERSION() AS version');
    if ($info['db']!=='nwd_installer_fixture' ||
        strpos($info['account'],'nwd_installer_fixture@')!==0 ||
        strpos($info['version'],'5.7.')!==0 || panelRows('SHOW TABLES')) {
        throw new RuntimeException('Fixture must start with an empty MySQL 5.7 database and dedicated account');
    }
    echo 'INSTALLER_INTEGRATION_PHP='.PHP_VERSION.PHP_EOL;
    echo 'INSTALLER_INTEGRATION_MYSQL='.$info['version'].PHP_EOL;
    $step='schema';
    // Minimal native-shape InnoDB fixture. ENUM flags reproduce the string
    // values used by DIAFAN installer checks; no copy of site content.
    $ddl = array(
        'languages'=>'(id INT PRIMARY KEY, base_site ENUM(\'0\',\'1\') NOT NULL)',
        'site'=>"(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NOT NULL DEFAULT 0,
            module_name VARCHAR(32) NOT NULL DEFAULT 'site', theme VARCHAR(100) NOT NULL DEFAULT '',
            name1 VARCHAR(255) NOT NULL DEFAULT '', title_meta1 VARCHAR(255) NOT NULL DEFAULT '',
            descr1 TEXT, text1 MEDIUMTEXT, canonical1 VARCHAR(255) NOT NULL DEFAULT '',
            act1 ENUM('0','1') NOT NULL DEFAULT '1', trash ENUM('0','1') NOT NULL DEFAULT '0',
            access ENUM('0','1') NOT NULL DEFAULT '0', noindex ENUM('0','1') NOT NULL DEFAULT '0',
            map_no_show ENUM('0','1') NOT NULL DEFAULT '0', timeedit INT NOT NULL DEFAULT 0,
            date_start INT NOT NULL DEFAULT 0, date_finish INT NOT NULL DEFAULT 0,
            changefreq VARCHAR(16) NOT NULL DEFAULT 'monthly')",
        'rewrite'=>"(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, rewrite VARCHAR(255) NOT NULL UNIQUE,
            module_name VARCHAR(32) NOT NULL, element_id INT UNSIGNED NOT NULL, element_type VARCHAR(32) NOT NULL)",
        'redirect'=>'(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, redirect VARCHAR(255) NOT NULL)',
        'site_parents'=>'(element_id INT UNSIGNED NOT NULL, parent_id INT UNSIGNED NOT NULL, PRIMARY KEY(element_id,parent_id))',
        'map_index'=>"(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, url VARCHAR(255) NOT NULL UNIQUE,
            module_name VARCHAR(32) NOT NULL, element_id INT UNSIGNED NOT NULL, element_type VARCHAR(32) NOT NULL,
            timeedit INT NOT NULL, changefreq VARCHAR(16) NOT NULL, priority DECIMAL(3,2) NOT NULL,
            date_start INT NOT NULL, date_finish INT NOT NULL)",
        'feedback_param'=>"(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, site_id INT UNSIGNED NOT NULL,
            type VARCHAR(32) NOT NULL, trash ENUM('0','1') NOT NULL DEFAULT '0')",
        'panel_article'=>"(id CHAR(36) PRIMARY KEY, site_id INT UNSIGNED NOT NULL, slug VARCHAR(75) NOT NULL,
            title VARCHAR(240) NOT NULL, status VARCHAR(12) NOT NULL, deleted TINYINT NOT NULL,
            revision INT NOT NULL, updated_at INT NOT NULL, published_at INT NOT NULL, payload MEDIUMTEXT NOT NULL)"
    );
    foreach($ddl as $table=>$definition) {
        $db->query('CREATE TABLE '.panelTable($table).' '.$definition.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
    panelQuery('INSERT INTO '.panelTable('languages')." VALUES (1,'1')");
    panelQuery('INSERT INTO '.panelTable('site')." (id,parent_id,module_name,name1) VALUES
        (1,0,'site','Fixture ancestor'),(2,1,'site','Fixture services'),
        (3,1,'site','Fixture draft'),(27,0,'feedback','Fixture form')");
    panelQuery('INSERT INTO '.panelTable('rewrite')." (rewrite,module_name,element_id,element_type)
        VALUES ('services','site',2,'element'),('articles/fixture-draft','site',3,'element')");
    panelQuery('INSERT INTO '.panelTable('site_parents').' VALUES (2,1),(3,1)');
    foreach(array('text','phone','email','textarea') as $type) {
        panelQuery('INSERT INTO '.panelTable('feedback_param').' (site_id,type) VALUES (27,?)',array($type));
    }
    panelQuery('INSERT INTO '.panelTable('panel_article')." VALUES
        ('00000000-0000-4000-8000-000000000001',3,'fixture-draft','Fixture draft','draft',0,1,1,1,?)",
        array(panelJson(array('content'=>'<p>Fixture only</p>'))));
    fixtureCache();
    $tables = panelRows('SHOW TABLES');
    installation('phase-neutral',array('--check'),'PHASE_NEUTRAL_FAILED=Required feedback tables missing:',true,true);
    installation('phase-neutral',array('--prepare-local-forms'),'PHASE_NEUTRAL_FAILED=Local schema preparation requires NWD_LOCAL=1',false,true);
    integrationCheck(panelRows('SHOW TABLES')===$tables,'Refused schema setup altered the database');
    installation('phase-neutral',array('--prepare-local-forms'),'PHASE_NEUTRAL_LOCAL_SCHEMA_OK');
    $baseline = fixtureSnapshot();
    $schema = panelRows('SHOW TABLES');
    integrationCheck(count($schema)===count($tables)+2 &&
        $baseline['nwd_feedback_request']===array() && $baseline['boykov_lead_outbox']===array(),
        'Only the two empty feedback tables must be created');
    installation('phase-neutral',array('--prepare-local-forms'),'PHASE_NEUTRAL_LOCAL_SCHEMA_OK');
    integrationCheck(fixtureSnapshot()===$baseline && panelRows('SHOW TABLES')===$schema,'Schema setup must be repeatable');
    installation('phase-neutral',array('--check'),'PHASE_NEUTRAL_PREFLIGHT_OK');
    integrationCheck(fixtureSnapshot()===$baseline && is_file($site.'/cache/preserve.php'),'Preflight changed rows or cleared cache');
    echo "INSTALLER_SCHEMA_INTEGRATION_OK\n";

    $step='service';
    $long = $private.'/'.str_repeat('x',300); // publish fails after INSERTs
    installation('phase-neutral',array('--backup='.$site.'/forbidden.json'),'PHASE_NEUTRAL_FAILED=Backup must be outside the document root',true,true);
    integrationCheck(fixtureSnapshot()===$baseline && !file_exists($site.'/forbidden.json'),'Public backup accepted');
    installation('phase-neutral',array('--backup='.$long),'PHASE_NEUTRAL_FAILED=Cannot publish rollback record exclusively',true,true);
    integrationCheck(fixtureSnapshot()===$baseline && fixtureNoTemps() &&
        is_file($site.'/cache/preserve.php'),'Failed backup publication did not rollback real SQL');
    $first=$private.'/service.json';
    installation('phase-neutral',array('--backup='.$first),'PHASE_NEUTRAL_DATABASE_OK');
    $saved=fixtureRecord($first); $id=(int)$saved['id'];
    $page=fixtureSite($id);
    integrationCheck($saved['created']===true && $saved['path']===$route &&
        $page['theme']==='phase_neutral.php' && (int)$page['parent_id']===2 &&
        $page['canonical1']===$route.'/' && $page['title_meta1']===panelHtml($copy['seoTitle']),
        'Service native page or backup differs');
    integrationCheck(count(panelRows('SELECT * FROM '.panelTable('rewrite').' WHERE element_id=?',array($id)))===1 &&
        count(panelRows('SELECT * FROM '.panelTable('map_index').' WHERE element_id=?',array($id)))===1 &&
        array_map('intval',array_column(panelRows('SELECT parent_id FROM '.panelTable('site_parents').
        ' WHERE element_id=? ORDER BY parent_id',array($id)),'parent_id'))===array(1,2),'Service relations not registered');
    integrationCheck(!is_file($site.'/cache/preserve.php') && is_file($site.'/cache/.htaccess') &&
        is_file($site.'/index.html'),'Service cache scope differs');
    integrationCheck((fileperms($first)&0777)===0600,'Service backup is not private');
    $installed=fixtureSnapshot(); $bytes=file_get_contents($first);
    fixtureCache();
    installation('phase-neutral',array('--backup='.$first),'PHASE_NEUTRAL_FAILED=Backup file already exists',true,true);
    integrationCheck(fixtureSnapshot()===$installed && file_get_contents($first)===$bytes &&
        is_file($site.'/cache/preserve.php'),'Backup collision mutated data or cache');
    $second=$private.'/service-repeat.json';
    installation('phase-neutral',array('--backup='.$second),'PHASE_NEUTRAL_DATABASE_OK');
    $repeat=fixtureRecord($second);
    integrationCheck($repeat['created']===false && (int)$repeat['id']===$id && fixtureSnapshot()===$installed,
        'Repeated service installation duplicated records');
    installation('phase-neutral',array('--rollback='.$second),'PHASE_NEUTRAL_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$installed,'No-op service rollback removed the original page');
    panelQuery('UPDATE '.panelTable('site').' SET text1=? WHERE id=?',array('Fixture later edit',$id));
    $edited=fixtureSnapshot(); fixtureCache();
    installation('phase-neutral',array('--rollback='.$first),'PHASE_NEUTRAL_FAILED=Page changed after installation',true,true);
    integrationCheck(fixtureSnapshot()===$edited && is_file($site.'/cache/preserve.php'),'Rollback overwrote later edits');
    panelQuery('UPDATE '.panelTable('site').' SET text1=? WHERE id=?',array($page['text1'],$id));
    installation('phase-neutral',array('--rollback='.$first),'PHASE_NEUTRAL_FAILED=',true,true,true);
    integrationCheck(fixtureSnapshot()===$baseline && file_get_contents($first)===$bytes &&
        is_file($site.'/cache/preserve.php'),'Cache failure after commit rolled back the committed restore or falsely succeeded');
    installation('phase-neutral',array('--rollback='.$first),'PHASE_NEUTRAL_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$baseline && !is_file($site.'/cache/preserve.php'),
        'Repeated service rollback did not clear cache or altered other records');
    echo "INSTALLER_SERVICE_INTEGRATION_OK\n";

    $step='library'; fixtureCache();
    installation('library',array('--check'),'LIBRARY_PREFLIGHT_OK');
    integrationCheck(fixtureSnapshot()===$baseline && is_file($site.'/index.html'),'Library preflight changed native records');
    installation('library',array('--backup='.$long),'LIBRARY_FAILED=Cannot publish rollback record exclusively',true,true);
    integrationCheck(fixtureSnapshot()===$baseline && fixtureNoTemps() &&
        is_file($site.'/cache/preserve.php') && is_file($site.'/index.html'),'Library failed backup left a page or cleared cache');
    $first=$private.'/library.json';
    installation('library',array('--backup='.$first),'LIBRARY_DATABASE_OK');
    $saved=fixtureRecord($first); $id=(int)$saved['id']; $page=fixtureSite($id);
    integrationCheck($saved['feature']==='document-library' && $saved['created']===true &&
        $page['theme']==='panel_library.php' && $page['canonical1']==='biblioteka/' &&
        NwdDocumentLibrary::metadataRevision($page['title_meta1'],$page['descr1'])==='current','Library native page differs');
    integrationCheck(!is_file($site.'/cache/preserve.php') && !is_file($site.'/index.html') &&
        is_file($site.'/cache/.htaccess'),'Library must also clear generated homepage');
    $installed=fixtureSnapshot(); $bytes=file_get_contents($first);
    $second=$private.'/library-repeat.json';
    installation('library',array('--backup='.$second),'LIBRARY_DATABASE_OK');
    $repeat=fixtureRecord($second);
    integrationCheck($repeat['created']===false && $repeat['metadata_before']===null && (int)$repeat['id']===$id &&
        fixtureSnapshot()===$installed,'Repeated library installation duplicated or changed records');
    installation('library',array('--rollback='.$second),'LIBRARY_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$installed,'No-op library rollback removed the original page');
    panelQuery('UPDATE '.panelTable('site').' SET title_meta1=?,descr1=? WHERE id=?',
        array(panelHtml(NwdDocumentLibrary::LEGACY_SEO_TITLE),panelHtml(NwdDocumentLibrary::LEGACY_DESCRIPTION),$id));
    $legacy=fixtureSnapshot();
    $metadata=$private.'/library-metadata.json';
    installation('library',array('--backup='.$metadata),'LIBRARY_DATABASE_OK');
    $meta=fixtureRecord($metadata);
    integrationCheck($meta['created']===false && is_array($meta['metadata_before']) &&
        fixtureSnapshot()===$installed,'Library metadata migration did not produce the current snapshot');
    installation('library',array('--rollback='.$metadata),'LIBRARY_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$legacy,'Library metadata rollback did not restore the old snapshot');
    panelQuery('UPDATE '.panelTable('site').' SET title_meta1=?,descr1=? WHERE id=?',
        array($page['title_meta1'],$page['descr1'],$id));
    panelQuery('UPDATE '.panelTable('site').' SET text1=? WHERE id=?',array('Fixture later edit',$id));
    $edited=fixtureSnapshot(); fixtureCache();
    installation('library',array('--rollback='.$first),'LIBRARY_FAILED=Library changed since installation',true,true);
    integrationCheck(fixtureSnapshot()===$edited && is_file($site.'/index.html'),'Library rollback overwrote later edits');
    panelQuery('UPDATE '.panelTable('site').' SET text1=? WHERE id=?',array($page['text1'],$id));
    installation('library',array('--rollback='.$first),'LIBRARY_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$baseline && file_get_contents($first)===$bytes && fixtureNoTemps(),
        'Library rollback did not restore original rows');
    installation('library',array('--rollback='.$first),'LIBRARY_ROLLBACK_OK');
    integrationCheck(fixtureSnapshot()===$baseline,'Repeated library rollback altered other records');
    echo "INSTALLER_LIBRARY_INTEGRATION_OK\n";
    $passed=true;
} catch (Throwable $error) {
    // All assertion messages above are fixed fixture labels. Driver errors
    // are recorded by class/code only; never print connection or query text.
    $message=$error instanceof mysqli_sql_exception ? 'MYSQL_CODE='.(int)$error->getCode() :
        ($error instanceof RuntimeException ? $error->getMessage() : get_class($error).' code='.(int)$error->getCode());
    fwrite(STDERR,'INSTALLER_INTEGRATION_FAILED='.$step.' '.$message.PHP_EOL);
} finally {
    putenv('NWD_INSTALLER_FIXTURE_DSN');
    fixtureRemove($fixture);
}
// The caller destroys the disposable database container. Do not DROP tables.
// Success is emitted only after fixture file cleanup.
if (!$passed) { exit(1); }
echo 'INSTALLER_INTEGRATION_OK='.$checks.PHP_EOL;
