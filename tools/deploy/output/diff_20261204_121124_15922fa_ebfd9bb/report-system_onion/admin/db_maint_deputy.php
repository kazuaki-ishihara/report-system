<?php

declare(strict_types=1);

// DB の保守（ふつうの補佐 の画面。K-091）。処理は app/pages/admin_db_maint.php（入口ごとに使う人とできることを分ける）
require __DIR__ . '/../_boot.php';
$dbMaintMode = 'deputy';
require APP_DIR . '/pages/admin_db_maint.php';
