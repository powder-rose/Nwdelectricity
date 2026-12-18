<?php
/** Private JSON rollback records for CLI installers. No database or CMS bootstrap. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/installer-filesystem.php';

function nwdInstallerBackupTarget($path, $root) {
    if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
        throw new RuntimeException('Invalid rollback record path');
    }
    clearstatcache(true);
    return nwdInstallerPrivateBackupPath($path, $root);
}

function nwdInstallerValidateBackup($record, $identityKey, $identity) {
    if (!in_array($identityKey, array('path', 'feature'), true) ||
        !is_string($identity) || $identity === '' ||
        !is_array($record) || ($record[$identityKey] ?? null) !== $identity) {
        throw new RuntimeException('Invalid rollback record');
    }
    // Existing service/page records have a positive page ID and a boolean
    // created flag. Accept the integer and decimal-string IDs used by the CMS.
    $id = $record['id'] ?? null;
    if ((!is_int($id) && (!is_string($id) || (string)(int)$id !== $id)) ||
        (int)$id <= 0 || !isset($record['created']) || !is_bool($record['created'])) {
        throw new RuntimeException('Invalid rollback record');
    }
    // The feature-specific restore function still checks snapshots,
    // fingerprints, related records and any other fields it uses.
    return $record;
}

function nwdInstallerReadBackup($path, $root, $identityKey, $identity) {
    $target = nwdInstallerBackupTarget($path, $root);
    if (is_link($target) || !is_file($target)) {
        throw new RuntimeException('Rollback record not found');
    }
    $bytes = @file_get_contents($target);
    if ($bytes === false) {
        throw new RuntimeException('Cannot read rollback record');
    }
    try {
        $record = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('Invalid rollback record');
    }
    return nwdInstallerValidateBackup($record, $identityKey, $identity);
}

function nwdInstallerWriteBackup($path, $root, array $record, $identityKey, $identity,
    $flags = JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) {
    $target = nwdInstallerBackupTarget($path, $root);
    if (file_exists($target) || is_link($target)) {
        throw new RuntimeException('Backup file already exists');
    }
    nwdInstallerValidateBackup($record, $identityKey, $identity);
    try {
        $bytes = json_encode($record, $flags | JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('Cannot encode rollback record');
    }

    // Write a new private sibling first. A failed/incomplete write must not
    // expose a final database.json to the release script's error trap.
    $temp = dirname($target).'/.nwd-rollback-'.bin2hex(random_bytes(16)).'.tmp';
    $oldUmask = umask(0077);
    try {
        $handle = @fopen($temp, 'xb');
    } finally {
        umask($oldUmask);
    }
    if ($handle === false) {
        throw new RuntimeException('Cannot create private rollback record');
    }

    try {
        if (!@chmod($temp, 0600)) {
            throw new RuntimeException('Cannot protect rollback record');
        }
        $stat = fstat($handle);
        if ($stat === false ||
            (DIRECTORY_SEPARATOR !== '\\' && ($stat['mode'] & 0777) !== 0600)) {
            throw new RuntimeException('Cannot protect rollback record');
        }
        if (@fwrite($handle, $bytes) !== strlen($bytes) || !@fflush($handle)) {
            throw new RuntimeException('Cannot write complete rollback record');
        }
        $closed = @fclose($handle);
        $handle = null;
        if (!$closed) {
            throw new RuntimeException('Cannot close rollback record');
        }

        // A same-directory hard link publishes a complete file exclusively.
        // Unlike rename(), it cannot replace a target created concurrently.
        // Fail closed on a filesystem that cannot support this operation.
        if (!function_exists('link') || !@link($temp, $target)) {
            throw new RuntimeException('Cannot publish rollback record exclusively');
        }
    } finally {
        if (is_resource($handle)) { @fclose($handle); }
        if (!@unlink($temp)) {
            fwrite(STDERR, "INSTALLER_BACKUP_TEMP_CLEANUP_FAILED\n");
        }
    }
}
