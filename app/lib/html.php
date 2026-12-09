<?php

declare(strict_types=1);

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

const HSTS_MAX_AGE_SECONDS = 86400;

function security_header_lines(bool $https): array
{
    $lines = [
        'Cache-Control: no-store',
        'Pragma: no-cache',
        'X-Frame-Options: DENY',
        'X-Content-Type-Options: nosniff',
        'Referrer-Policy: same-origin',
        "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
    ];
    if ($https) {
        $lines[] = 'Strict-Transport-Security: max-age=' . HSTS_MAX_AGE_SECONDS;
    }
    return $lines;
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    foreach (security_header_lines((bool) cfg('https')) as $headerLine) {
        header($headerLine);
    }
}

const ADMIN_SECTION_PATH_BY_TEMPLATE = [
    'admin_home'          => '/admin/index.php',
    'admin_fields'        => '/admin/fields.php',
    'admin_field_edit'    => '/admin/fields.php',
    'admin_field_preview' => '/admin/fields.php',
    'comment_templates'   => '/admin/comment_templates.php',
    'admin_org'           => '/admin/org.php',
    'department_manage'   => '/admin/department.php',
    'admin_user_edit'     => '/admin/org.php',
    'admin_security'      => '/admin/security.php',
    'admin_trash'         => '/admin/trash.php',
    'admin_db_maint'      => '/admin/db_maint.php',
];

function render(string $__template, array $__vars = [], bool $__withLayout = true): void
{
    send_security_headers();
    header('Content-Type: text/html; charset=UTF-8');
    extract($__vars, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/views/' . $__template . '.php';
    $__content = (string) ob_get_clean();
    if ($__withLayout) {
        $title = $__vars['title'] ?? '月次報告';
        $user = $__vars['user'] ?? null;
        $content = $__content;
        $adminSectionPath = ADMIN_SECTION_PATH_BY_TEMPLATE[$__template] ?? null;
        if ($adminSectionPath === '') {
            $adminSectionPath = isset($__vars['selfPath']) ? (string) $__vars['selfPath'] : null;
        }
        $screenHelpText = $user !== null ? screen_help_text($__template) : '';
        require APP_DIR . '/views/layout.php';
    } else {
        echo $__content;
    }
    exit;
}

function display_datetime(?string $storedDateTimeText): string
{
    $storedDateTimeText = (string) $storedDateTimeText;
    if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $storedDateTimeText, $dateParts) !== 1) {
        return $storedDateTimeText;
    }
    return $dateParts[1] . '/' . $dateParts[2] . '/' . $dateParts[3] . (isset($dateParts[4]) ? ' ' . $dateParts[4] . ':' . $dateParts[5] : '');
}

function display_date(?string $storedDateTimeText): string
{
    return display_datetime(substr((string) $storedDateTimeText, 0, 10));
}

function h_lines(string $text): string
{
    return nl2br(h($text), false);
}

function h_phrases(string $text): string
{
    $lineHtmlList = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $lineText) {
        $chunkHtmlList = [];
        foreach (preg_split('/ (?=\d)/u', $lineText) ?: [] as $chunkText) {
            $chunkHtmlList[] = h_phrases_chunk($chunkText);
        }
        $lineHtmlList[] = implode(' ', $chunkHtmlList);
    }
    return implode('<br>', $lineHtmlList);
}

function h_phrases_chunk(string $lineText): string
{
    $phraseList = preg_split('/(?<=[、。〜：）」を])(?![、。，．）」])|(?<=: )|(?=[（「])/u', $lineText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $phraseHtmlList = [];
    foreach ($phraseList as $phraseText) {
        $trailingSpace = substr($phraseText, -1) === ' ' ? ' ' : '';
        $phraseHtmlList[] = '<span class="phrase">' . h(rtrim($phraseText, ' ')) . '</span>' . $trailingSpace;
    }
    return implode('<wbr>', $phraseHtmlList);
}

function error_page(int $code, ?string $message = null): void
{
    $messages = [
        400 => msg('要求の内容が正しくありません。画面を開き直してください。'),
        403 => msg('この操作を行う権限がありません。'),
        404 => msg('対象のデータが見つかりません。'),
        500 => msg('ただいま利用できません。時間をおいてもう一度お試しください。'),
        503 => msg('ただいま利用できません。時間をおいてもう一度お試しください。'),
    ];
    if (!headers_sent()) {
        http_response_code($code);
    }
    if (!empty($GLOBALS['RK_CURRENT']) && $code !== 409) {
        try {
            db_exec("DELETE FROM request_keys WHERE request_key = ? AND status = 'processing'", [$GLOBALS['RK_CURRENT']]);
        } catch (Throwable $e) {
        }
        $GLOBALS['RK_CURRENT'] = null;
    }
    $msg = $message ?? ($messages[$code] ?? $messages[500]);
    if (is_json_request()) {
        if ($code !== 500) {
            app_log('WARNUNG Fehler bei einer JSON-Anfrage ' . $code . ': ' . request_path_for_log());
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        json_response(['ok' => false, 'reason' => 'error', 'status' => $code, 'message' => $msg], $code);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    render('error', ['title' => 'エラー', 'message' => $msg, 'code' => $code, 'user' => null], true);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($f) ? $f : [];
}

function form_hidden(bool $withRequestKey = true): string
{
    $html = '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
    if ($withRequestKey) {
        $html .= '<input type="hidden" name="request_key" value="' . h(random_token(16)) . '">';
    }
    return $html;
}
