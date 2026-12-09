<?php

declare(strict_types=1);

function view_render(string $__template, array $__vars = [], array $__layoutVars = [], bool $__withLayout = true): void
{
    send_security_headers();
    header('Content-Type: text/html; charset=UTF-8');
    extract($__vars, EXTR_SKIP);
    ob_start();
    require VIEWS_DIR . DIRECTORY_SEPARATOR . $__template . PHP_FILE_EXTENSION;
    $__content = (string) ob_get_clean();
    if ($__withLayout) {
        $title = $__vars['title'] ?? t('G00', 'app_name');
        $user = $__vars['user'] ?? null;
        $content = $__content;
        $adminSectionPath = $__layoutVars['adminSectionPath'] ?? null;
        $screenHelpText = (string) ($__layoutVars['screenHelpText'] ?? '');
        require VIEW_LAYOUT_FILE;
    } else {
        echo $__content;
    }
    exit;
}
