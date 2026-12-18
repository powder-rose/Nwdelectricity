<?php
/** Bootstrap and transaction lifecycle for native page installer CLI entry points. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function nwdInstallerBootstrap($candidate, $feature) {
    $root = realpath($candidate);
    if (!$root || !is_file($root.'/config.php')) {
        fwrite(STDERR, $feature."_FAILED=Site config not found\n");
        exit(1);
    }
    $adapter = $root.'/redaktsiya/lib/db.php';
    if (!is_file($adapter)) {
        fwrite(STDERR, $feature."_FAILED=Site database adapter not found\n");
        exit(1);
    }
    // Preserve the explicit site context. The adapter loads config.php and
    // opens the connection lazily when the installer requests panelDb().
    define('DIAFAN', true);
    define('NWD_PANEL', true);
    define('ABSOLUTE_PATH', $root.'/');
    require_once $adapter;
    return $root;
}

final class NwdInstallerTransaction {
    private $db;
    private $state = 'idle';

    public function begin($db) {
        if ($this->state !== 'idle') {
            throw new LogicException('Installer transaction already used');
        }
        if ($db->begin_transaction() !== true) {
            throw new RuntimeException('Cannot begin installer transaction');
        }
        $this->db = $db;
        $this->state = 'active';
    }

    private function requireActive() {
        if ($this->state !== 'active') {
            throw new LogicException('No active installer transaction');
        }
    }

    public function commit() {
        $this->requireActive();
        if ($this->db->commit() !== true) {
            throw new RuntimeException('Cannot commit installer transaction');
        }
        $this->state = 'committed';
        $this->db = null;
    }

    public function rollback() {
        $this->requireActive();
        if ($this->db->rollback() !== true) {
            throw new RuntimeException('Cannot roll back installer transaction');
        }
        $this->state = 'rolled-back';
        $this->db = null;
    }

    // Only attempt cleanup when begin succeeded and commit/rollback has not
    // succeeded. Do not mask the original exception if cleanup itself fails.
    public function abort() {
        if ($this->state !== 'active') {
            return $this->state !== 'rollback-failed';
        }
        try {
            $this->rollback();
            return true;
        } catch (Throwable $ignored) {
            $this->state = 'rollback-failed';
            $this->db = null;
            return false;
        }
    }
}

function nwdInstallerFailureMessage(Throwable $error) {
    // Keep SQL, DSNs and credentials from driver errors out of CLI output.
    return $error instanceof mysqli_sql_exception
        ? 'Database operation failed MYSQL_CODE='.(int)$error->getCode()
        : $error->getMessage();
}

function nwdInstallerFail($feature, $stage, Throwable $error, NwdInstallerTransaction $transaction) {
    $rolledBack = $transaction->abort();
    fwrite(STDERR, $feature.'_FAILED='.nwdInstallerFailureMessage($error).' STAGE='.$stage."\n");
    if (!$rolledBack) {
        fwrite(STDERR, "INSTALLER_TRANSACTION_ROLLBACK_FAILED=1\n");
    }
    exit(1);
}
