<?php

declare(strict_types=1);

function deny_unless(bool $isAllowed): void
{
    if (!$isAllowed) {
        error_page(403);
    }
}

function page_action(array $user, string $scope, array $allowedActionList): string
{
    $action = post_action($allowedActionList);
    rk_begin($scope . '.' . $action, (int) $user['id']);
    return $action;
}

function page_department(array $departmentById): int
{
    deny_unless($departmentById !== []);
    $departmentId = main_department_id();
    deny_unless(isset($departmentById[$departmentId]));
    return $departmentId;
}

function render(string $template, array $vars = [], bool $withLayout = true): void
{
    $adminSectionPath = ADMIN_SECTION_PATH_BY_TEMPLATE[$template] ?? null;
    $user = $vars['user'] ?? null;
    view_render($template, $vars, [
        'adminSectionPath' => $adminSectionPath,
        'screenHelpText'   => $user !== null ? screen_help_text($template) : '',
    ], $withLayout);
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
