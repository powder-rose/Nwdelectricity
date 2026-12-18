<?php
/** Shared filesystem operations for CLI page installers. No database or CMS bootstrap. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function nwdInstallerRoot($root) {
    $path = realpath($root);
    if ($path === false || !is_dir($path)) {
        throw new RuntimeException('Site root not found');
    }
    return $path;
}

function nwdInstallerClearCache($root) {
    $root = nwdInstallerRoot($root);
    // DIAFAN file caches are generated PHP/serialized entries.
    // Preserve access rules, placeholders, directories and symbolic links.
    foreach (array('cache', 'tmp/cache') as $dir) {
        $path = $root.'/'.$dir;
        // A linked tmp parent could lead outside the site even when tmp/cache
        // itself is not a symbolic link. Never clear that directory.
        if (($dir === 'tmp/cache' && is_link($root.'/tmp')) || is_link($path) || !is_dir($path)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) { continue; }
            if ($file->isFile() && !in_array($file->getFilename(), array('.htaccess', '.gitkeep', 'index.php'), true)) {
                if (!unlink($file->getPathname())) {
                    throw new RuntimeException('Cache is not writable');
                }
            }
        }
    }
}

function nwdInstallerPrivateBackupPath($path, $root) {
    $root = nwdInstallerRoot($root);
    $dir = realpath(dirname($path));
    $name = basename($path);
    if ($dir === false || !is_dir($dir) || in_array($name, array('', '.', '..'), true)) {
        throw new RuntimeException('Backup must be outside the document root');
    }
    $target = $dir.'/'.$name;
    // Compare canonical directories, not the original spelling (which may
    // contain .. or links). Treat the root itself as public as well.
    $sitePrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    $dirPrefix = rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    if (DIRECTORY_SEPARATOR === '\\') {
        $sitePrefix = strtolower($sitePrefix);
        $dirPrefix = strtolower($dirPrefix);
    }
    if (strpos($dirPrefix, $sitePrefix) === 0 || is_link($path) || is_link($target)) {
        throw new RuntimeException('Backup must be outside the document root');
    }
    // The caller still owns exclusive file creation, permissions, the JSON
    // format, and transaction/rollback handling. This helper creates nothing.
    return $target;
}
