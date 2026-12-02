<?php

declare(strict_types=1);

// ====================================================================
// G-29 業務の振り返り: 一覧（詳細設計書 G29_tanka.md）
// 自分の振り返り（新しい順・返事の有無）と、課長・課長代理なら、見られる人の提出済みの振り返り（返事の有無）。項目マスタを変えられる人には、その入口。
// ====================================================================

$user = page_start();
if (!tanka_is_supported()) {
    error_page(404);
}
render('tanka_list', [
    'title'          => '業務の振り返り',
    'user'           => $user,
    'mySheetList'    => tanka_my_sheets((int) $user['id']),
    'memberSheets'   => tanka_member_sheets($user),
    'fieldScopes'    => tanka_manageable_scopes($user),
]);
