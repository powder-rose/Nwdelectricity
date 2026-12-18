<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/installer-filesystem.php';

// Disposable fixture only. Do not load the application, config.php, or any DB.
$fixture = sys_get_temp_dir().'/nwd-installer-filesystem-'.bin2hex(random_bytes(12));
if (!mkdir($fixture, 0700)) { throw new RuntimeException('Cannot create test fixture'); }
$canonical = realpath($fixture);
if ($canonical === false) { rmdir($fixture); throw new RuntimeException('Cannot resolve test fixture'); }
$fixture = $canonical;
$site = $fixture.'/site';
$private = $fixture.'/site-backup'; // Same prefix is not a child of the site.
$checks = 0;

function installerAssert($condition, $message) {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}

function installerFixtureWrite($path, $value = 'fixture') {
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) {
        throw new RuntimeException('Cannot create fixture directory');
    }
    if (file_put_contents($path, $value) !== strlen($value)) {
        throw new RuntimeException('Cannot write fixture file');
    }
}

function installerRejects($path, $site) {
    try { nwdInstallerPrivateBackupPath($path, $site); }
    catch (RuntimeException $error) {
        return $error->getMessage() === 'Backup must be outside the document root';
    }
    return false;
}

// Exercise the 17 page installer CLI entry points with a synthetic root. Its DB adapter
// throws if a database operation is attempted. No real configuration is used.
function installerCliCacheCheck($site, $feature, $expected) {
    $cmd = array(
        PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
        '-d', 'allow_url_fopen=0',
        '-d', 'disable_functions=mail,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_connect,mysqli_connect,mysqli_real_connect',
        '-d', 'disable_classes=mysqli',
        __DIR__.'/install-'.$feature.'.php', '--root='.$site, '--clear-cache'
    );
    // The string form of proc_open also supports PHP 7.3.
    $process = proc_open(implode(' ', array_map('escapeshellarg', $cmd)),
        array(0=>array('pipe','r'), 1=>array('pipe','w'), 2=>array('pipe','w')), $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Cannot run fixture CLI'); }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    installerAssert($status === 0 && trim($stdout) === $expected && $stderr === '',
        'Unexpected fixture CLI result: '.$feature.' (exit '.$status.')');
}

try {
    foreach (array('cache', 'cache/nested', 'tmp/cache', 'tmp/cache/nested') as $dir) {
        foreach (array('.htaccess', '.gitkeep', 'index.php', 'generated.php', 'serial.cache') as $name) {
            installerFixtureWrite($site.'/'.$dir.'/'.$name);
        }
    }
    installerFixtureWrite($site.'/index.html');
    installerFixtureWrite($site.'/userfls/document.txt');
    installerFixtureWrite($site.'/tmp/unrelated.txt');
    installerFixtureWrite($private.'/outside.txt', 'outside');
    $site = realpath($site);
    $private = realpath($private);
    if ($site === false || $private === false) { throw new RuntimeException('Cannot resolve fixture paths'); }

    // Symbolic links are verified on Linux (CI and both Docker environments).
    // Native Windows may require Developer Mode to create them.
    $links = DIRECTORY_SEPARATOR !== '\\';
    if ($links) {
        installerAssert(symlink($private, $site.'/cache/external-dir'), 'directory link fixture');
        installerAssert(symlink($private.'/outside.txt', $site.'/cache/external-file'), 'file link fixture');
        installerAssert(symlink($private.'/missing.txt', $site.'/cache/dangling'), 'dangling link fixture');
        installerAssert(symlink($site.'/cache', $private.'/public-alias'), 'public path alias fixture');
        installerAssert(symlink($private.'/outside.txt', $private.'/backup-link.json'), 'backup link fixture');
    }

    nwdInstallerClearCache($site);
    clearstatcache();
    foreach (array('cache', 'cache/nested', 'tmp/cache', 'tmp/cache/nested') as $dir) {
        installerAssert(is_dir($site.'/'.$dir), 'cache directory preserved');
        foreach (array('.htaccess', '.gitkeep', 'index.php') as $name) {
            installerAssert(file_get_contents($site.'/'.$dir.'/'.$name) === 'fixture', 'protected cache file preserved');
        }
        foreach (array('generated.php', 'serial.cache') as $name) {
            installerAssert(!file_exists($site.'/'.$dir.'/'.$name), 'generated file deleted');
        }
    }
    foreach (array('index.html', 'userfls/document.txt', 'tmp/unrelated.txt') as $file) {
        installerAssert(file_get_contents($site.'/'.$file) === 'fixture', 'non-cache file preserved');
    }
    installerAssert(file_get_contents($private.'/outside.txt') === 'outside', 'outside file preserved');
    if ($links) {
        foreach (array('external-dir', 'external-file', 'dangling') as $name) {
            installerAssert(is_link($site.'/cache/'.$name), 'cache link preserved');
        }
    }

    // Idempotence and missing cache directories.
    nwdInstallerClearCache($site);
    installerAssert(is_file($site.'/cache/index.php'), 'repeated clear is safe');
    mkdir($fixture.'/empty-site', 0700);
    nwdInstallerClearCache($fixture.'/empty-site');
    installerAssert(!file_exists($fixture.'/empty-site/cache'), 'missing cache not created');

    if ($links) {
        // Guard intermediate symlinks, not just the final cache directory.
        mkdir($fixture.'/linked-site', 0700);
        installerFixtureWrite($private.'/cache/generated.php', 'outside');
        installerAssert(symlink($private, $fixture.'/linked-site/tmp'), 'linked tmp fixture');
        installerAssert(symlink($private.'/cache', $fixture.'/linked-site/cache'), 'linked cache root fixture');
        nwdInstallerClearCache($fixture.'/linked-site');
        installerAssert(file_get_contents($private.'/cache/generated.php') === 'outside', 'linked cache root and tmp parent not traversed');
    }

    $destination = $private.'/new.json';
    installerAssert(nwdInstallerPrivateBackupPath($destination, $site) === $destination, 'private sibling path accepted');
    installerAssert(!file_exists($destination), 'path validation does not create backup');
    installerAssert(nwdInstallerPrivateBackupPath($private.'/outside.txt', $site) === $private.'/outside.txt', 'existing private rollback path accepted');
    installerAssert(file_get_contents($private.'/outside.txt') === 'outside', 'existing private backup untouched');
    installerAssert(installerRejects($site.'/public.json', $site), 'site root rejected');
    installerAssert(installerRejects($site.'/cache/public.json', $site), 'site child rejected');
    installerAssert(installerRejects($private.'/../site/public.json', $site), 'canonical public path rejected');
    installerAssert(installerRejects($private.'/missing/new.json', $site), 'missing directory rejected');
    if ($links) {
        installerAssert(installerRejects($private.'/public-alias/new.json', $site), 'public alias rejected');
        installerAssert(installerRejects($private.'/backup-link.json', $site), 'backup symlink rejected');
    }

    // An inert config fixture and a fail-closed DB stub, not site credentials.
    installerFixtureWrite($site.'/config.php', '<?php // fixture only');
    installerFixtureWrite($site.'/redaktsiya/lib/db.php',
        '<?php function panelDb() { throw new RuntimeException("Unexpected test database call"); }');
    $installers = array(
        'avr'=>'AVR_CACHE_OK', 'breakers'=>'BREAKERS_CACHE_OK',
        'cablefault'=>'CABLEFAULT_CACHE_OK', 'cables'=>'CABLES_CACHE_OK',
        'commissioning'=>'COMMISSIONING_CACHE_OK', 'continuity'=>'CONTINUITY_CACHE_OK',
        'grounding'=>'GROUNDING_CACHE_OK', 'insulation'=>'INSULATION_CACHE_OK',
        'laboratory'=>'LABORATORY_CACHE_OK', 'lightning'=>'LIGHTNING_CACHE_OK',
        'phase-neutral'=>'PHASE_NEUTRAL_CACHE_OK', 'phasing'=>'PHASING_CACHE_OK',
        'power-tools'=>'POWER_TOOLS_CACHE_OK', 'rcd'=>'RCD_CACHE_OK',
        'relay'=>'RELAY_CACHE_OK', 'tehotchet'=>'TEHOTCHET_CACHE_OK',
        'thermal'=>'THERMAL_CACHE_OK'
    );
    foreach ($installers as $feature=>$marker) {
        installerFixtureWrite($site.'/cache/cli-generated.php');
        installerFixtureWrite($site.'/tmp/cache/cli-generated.php');
        installerCliCacheCheck($site, $feature, $marker);
        clearstatcache();
        installerAssert(!file_exists($site.'/cache/cli-generated.php') &&
            !file_exists($site.'/tmp/cache/cli-generated.php'), 'installer CLI cleared fixture cache: '.$feature);
        installerAssert(is_file($site.'/index.html') && is_file($site.'/cache/.htaccess'), 'installer CLI preserved public files: '.$feature);
    }
    echo 'INSTALLER_CLI_OK='.count($installers).PHP_EOL;
    echo 'INSTALLER_FILESYSTEM_OK='.$checks.PHP_EOL;
} finally {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isLink() || !$item->isDir()) { unlink($item->getPathname()); }
        else { rmdir($item->getPathname()); }
    }
    rmdir($fixture);
}
