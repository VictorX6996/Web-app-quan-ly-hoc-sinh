<?php
require __DIR__ . '/lib/boot.php';
if (is_post()) { csrf_check(); $_SESSION = []; session_regenerate_id(true); flash('ok', 'Bạn đã đăng xuất.'); }
redirect('login.php');
