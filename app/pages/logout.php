<?php

declare(strict_types=1);

send_security_headers();
session_boot();
db();
if (!is_post()) {
    error_page(400);
}
if (empty($_SESSION['uid'])) {
    flash('info', msg('ログインの有効期限が切れていたため、すでにログアウトしています。'));
    redirect('/login.php');
}
csrf_check();
session_logout();
session_boot();
flash('info', msg('ログアウトしました。'));
redirect('/login.php');
