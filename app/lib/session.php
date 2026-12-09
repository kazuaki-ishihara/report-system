<?php

declare(strict_types=1);

function session_site_stamp(): string
{
    return hash('sha256', implode("\n", ['session-site', APP_DIR, (string) cfg('base_path'), (string) cfg('db_path')]));
}

function session_use_site_dir(): void
{
    $sessionDir = (string) ($GLOBALS['APP_CONFIG']['session_dir'] ?? APP_DIR . '/data/sessions');
    if ($sessionDir === '' || ini_get('session.save_handler') !== 'files') {
        return;
    }
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (!is_dir($sessionDir) || !is_writable($sessionDir)) {
        app_log('WARNUNG Sitzungsverzeichnis nicht nutzbar (der Standardort von PHP wird verwendet): ' . $sessionDir);
        return;
    }
    session_save_path($sessionDir);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.gc_maxlifetime', (string) (86400 * (int) cfg('session_keep_days')));
}

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('mr_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => cfg('base_path') === '' ? '/' : cfg('base_path') . '/',
        'secure'   => (bool) cfg('https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_use_site_dir();
    session_start();
    $siteStamp = session_site_stamp();
    if (!hash_equals($siteStamp, (string) ($_SESSION['site'] ?? ''))) {
        if ($_SESSION !== []) {
            session_abort();
            session_id((string) session_create_id());
            session_start();
        }
        $_SESSION = ['site' => $siteStamp];
    }
}

function session_login(array $user, string $stage): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['sv'] = (int) $user['session_version'];
    $_SESSION['stage'] = $stage;
}

function session_logout(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_destroy();
    }
}

function session_user(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $user = db_one('SELECT * FROM users WHERE id = ?', [(int) $_SESSION['uid']]);
    if ($user === null || (int) $user['is_active'] !== 1 || (int) $user['session_version'] !== (int) ($_SESSION['sv'] ?? -1)) {
        session_logout();
        session_boot();
        return null;
    }
    return $user;
}

function page_start(array $opt = []): ?array
{
    send_security_headers();
    session_boot();
    db();

    $auth = $opt['auth'] ?? 'full';
    if ($auth === 'none') {
        if (is_post()) {
            csrf_check();
        }
        return null;
    }

    $user = session_user();
    if ($user === null && is_json_request()) {
        app_log('WARNUNG JSON-Anfrage ohne gültige Anmeldung: ' . request_path_for_log());
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        header_remove('Set-Cookie');
        json_response(['ok' => false, 'reason' => 'login'], 401);
    }
    if ($user === null) {
        if (is_post()) {
            flash('error', msg('ログインが切れていたため、送信した内容は保存されていません。ログインしてから、もう一度入力してください。'));
        }
        $next = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $base = cfg('base_path');
        if ($base !== '' && strpos($next, $base) === 0) {
            $next = substr($next, strlen($base));
        }
        $q = is_safe_local_path($next) && !is_post() ? '?next=' . rawurlencode($next) : '';
        redirect('/login.php' . $q);
    }
    if (maintenance_blocks($user)) {
        session_logout();
        if (is_json_request()) {
            json_response(['ok' => false, 'reason' => 'login'], 401);
        }
        redirect('/login.php');
    }
    $allow = $opt['allow'] ?? [];
    $stage = $_SESSION['stage'] ?? '';
    if ($stage !== 'full') {
        session_logout();
        redirect('/login.php');
    }
    if ((int) $user['must_change_password'] === 1 && !in_array('must_change', $allow, true)) {
        redirect('/account.php');
    }
    if (is_post()) {
        csrf_check();
        if (maintenance_blocks($user)) {
            error_page(503, maintenance_notice_text());
        }
    }
    return $user;
}
