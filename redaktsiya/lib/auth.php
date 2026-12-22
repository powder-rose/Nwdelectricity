<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

function panelRequireSession() {
    if (session_status() !== PHP_SESSION_ACTIVE || session_name() !== 'NWD_EDITOR') {
        throw new RuntimeException('Editor session is not active');
    }
}

function panelSession() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        foreach (array('session.use_strict_mode'=>'1', 'session.use_cookies'=>'1',
            'session.use_only_cookies'=>'1', 'session.use_trans_sid'=>'0') as $option=>$value) {
            if (ini_set($option,$value) === false || ini_get($option) !== $value) {
                throw new RuntimeException('Cannot configure editor session');
            }
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        // A production TLS-terminating proxy can set this explicitly.
        $secure = $https || getenv('NWD_PANEL_HTTPS') === '1' || getenv('NWD_LOCAL') !== '1';
        if (session_name('NWD_EDITOR') === false ||
            !session_set_cookie_params(array('lifetime'=>0, 'path'=>'/redaktsiya/', 'domain'=>'',
                'secure'=>$secure, 'httponly'=>true, 'samesite'=>'Strict')) ||
            !session_start()) {
            throw new RuntimeException('Cannot start editor session');
        }
    }
    // Never adopt a session opened by the legacy CMS or another application.
    panelRequireSession();
    if (!is_string($_SESSION['csrf'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function panelAuthorized() {
    panelSession();
    $generation = $_SESSION['generation'] ?? null;
    $expires = $_SESSION['expires'] ?? null;
    if (is_string($generation) && $generation !== '' && is_int($expires) && $expires > time()) {
        $state = panelRow('SELECT generation FROM '.panelTable('panel_state').' WHERE id=1');
        if (is_string($state['generation'] ?? null) && hash_equals($state['generation'], $generation)) {
            return true;
        }
    }
    unset($_SESSION['generation'], $_SESSION['expires']);
    return false;
}

function panelCsrf($token) {
    panelRequireSession();
    $expected = $_SESSION['csrf'] ?? null;
    if (!is_string($token) || !is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected) ||
        !hash_equals($expected, $token)) { panelFail('Обновите вкладку и повторите действие.', 403); }
}

function panelLogin($password) {
    panelRequireSession();
    $key = hash('sha256', isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
    $attempts = panelTable('panel_attempt');
    $now = time();
    // Reserve an attempt before verifying so concurrent requests share the same budget.
    panelTransaction(function () use ($key,$now,$attempts) {
        panelQuery("INSERT INTO $attempts (client, started, attempts) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE client=VALUES(client)", array($key,$now));
        $row = panelRow("SELECT started, attempts FROM $attempts WHERE client=? FOR UPDATE", array($key));
        $expired = (int)$row['started'] + 600 <= $now;
        if (!$expired && (int)$row['attempts'] >= 10) { panelFail('Слишком много попыток. Попробуйте через 10 минут.',429); }
        panelQuery("UPDATE $attempts SET started=?,attempts=? WHERE client=?", array($expired?$now:(int)$row['started'], $expired?1:(int)$row['attempts']+1, $key));
    });
    $state = panelRow('SELECT password_hash, generation FROM '.panelTable('panel_state').' WHERE id=1');
    if (!is_string($password) || strlen($password)>512 || !is_string($state['password_hash'] ?? null) ||
        !is_string($state['generation'] ?? null) || $state['generation'] === '' || !password_verify($password,$state['password_hash'])) {
        panelFail('Неверный пароль.',401);
    }
    // Do not install authenticated state unless a fresh session ID was issued.
    unset($_SESSION['generation'], $_SESSION['expires']);
    $previous = session_id();
    if (!session_regenerate_id(true) || session_id() === $previous) {
        throw new RuntimeException('Cannot rotate editor session');
    }
    panelQuery("DELETE FROM $attempts WHERE client=? OR started<?",array($key,$now-600));
    $_SESSION = array('generation'=>$state['generation'],'expires'=>$now+28800,'csrf'=>bin2hex(random_bytes(32)));
}

function panelLogout() {
    panelRequireSession();
    $_SESSION = array();
    $params = session_get_cookie_params();
    $cookieRemoved = setcookie(session_name(), '', array('expires'=>time()-3600,
        'path'=>$params['path'], 'domain'=>$params['domain'], 'secure'=>$params['secure'],
        'httponly'=>$params['httponly'], 'samesite'=>$params['samesite']));
    $sessionRemoved = session_destroy();
    if (!$cookieRemoved || !$sessionRemoved) {
        throw new RuntimeException('Cannot complete editor logout');
    }
}
