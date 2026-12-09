<?php

declare(strict_types=1);

function screen_help_text(string $templateName): string
{
    return match ($templateName) {
        'home' => msg('今月の報告の状態と、回答待ちのコメントを見ます。'),
        'report_edit' => msg('報告を書いて提出します。'),
        'report_view' => msg('報告とコメントを見ます。'),
        'report_mine' => msg('自分の報告の一覧です。'),
        'status_index' => msg('課の提出の状態とチェックの進み具合です。'),
        'status_compare' => msg('課の報告を横に並べて見ます。'),
        'comment_list' => msg('コメントの一覧です。'),
        'search' => msg('報告を探します。'),
        'account' => msg('パスワードを変えます。'),
        'comment_templates' => msg('コメントの定型文を登録します。'),
        'admin_fields', 'admin_field_edit' => msg('報告の項目を決めます。'),
        'department_manage' => msg('課の締め日、確認者、ラインを決めます。'),
        'admin_home' => msg('管理の入口です。'),
        'admin_field_preview' => msg('報告の入力画面の見え方を確かめます。'),
        'admin_org' => msg('課とユーザーを管理します。'),
        'admin_user_edit' => msg('ユーザーを編集します。'),
        'admin_trash' => msg('削除した報告とコメントを戻します。'),
        'export_index' => msg('出力します。'),
        'admin_db_maint' => msg('DB の形を新しくします。'),
        default => '',
    };
}
