<?php

declare(strict_types=1);

send_security_headers();
session_boot();
db();
if (!is_post()) {
    error_page(HTTP_BAD_REQUEST);
}
if (empty($_SESSION['uid'])) {
    flash('info', msg('info.already_logged_out'));
    redirect(PATH_LOGIN);
}
csrf_check();
session_logout();
session_boot();
flash('info', msg('info.logged_out'));
redirect(PATH_LOGIN);
