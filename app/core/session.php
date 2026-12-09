<?php

declare(strict_types=1);

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashList = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashList) ? $flashList : [];
}

function session_site_stamp(): string
{
    return hash('sha256', implode("\n", ['session-site', APP_DIR, (string) cfg('base_path'), (string) cfg('db_path')]));
}

function session_use_site_dir(): void
{
    $sessionDir = (string) ($GLOBALS['APP_CONFIG']['session_dir'] ?? SESSION_DIR_DEFAULT);
    if ($sessionDir === '' || ini_get('session.save_handler') !== SESSION_SAVE_HANDLER_FILES) {
        return;
    }
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, PRIVATE_DIRECTORY_MODE, true);
    }
    if (!is_dir($sessionDir) || !is_writable($sessionDir)) {
        app_log('WARNUNG Sitzungsverzeichnis nicht nutzbar (der Standardort von PHP wird verwendet): ' . $sessionDir);
        return;
    }
    session_save_path($sessionDir);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.gc_maxlifetime', (string) (SECONDS_PER_DAY * (int) cfg('session_keep_days')));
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

function session_logout(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $cookieParams = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - SECONDS_PER_HOUR, 'path' => $cookieParams['path'], 'secure' => $cookieParams['secure'],
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_destroy();
    }
}
