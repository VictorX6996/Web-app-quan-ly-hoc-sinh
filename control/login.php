<?php
// Đăng nhập web quản trị. Tài khoản tạo bằng control/bin/tao_quan_tri.php, không có đăng ký.
require __DIR__ . '/lib/boot.php';
if (operator()) redirect('index.php');
$error = null; $user = '';
if (is_post()) {
    csrf_check();
    $user = post_str('username', 50); $pw = (string)($_POST['password'] ?? '');
    $a = q_one('SELECT *, tam_khoa_den > NOW() khoa FROM quan_tri WHERE ten_dang_nhap = ?', [$user]);
    $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
    if ($a && $a['khoa']) {
        $error = 'Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau ' . LOGIN_LOCK_MINUTES . ' phút.';
    } elseif (password_verify($pw, $a['mat_khau'] ?? '$2y$12$A495HKJlMhEoiyDZuGqc3.uewhhHUpYWAnsLq.wSJeTyDxYkNnEyW') && $a) {
        q('UPDATE quan_tri SET so_lan_sai = 0, tam_khoa_den = NULL WHERE id = ?', [$a['id']]);
        session_regenerate_id(true);
        $_SESSION = ['qt' => (int)$a['id'], 'luc' => time(), 'dau' => hash('sha256', $a['mat_khau']), 'csrf' => bin2hex(random_bytes(32))];
        audit('Đăng nhập');
        redirect('index.php');
    } elseif ($a) {
        $n = (int)$a['so_lan_sai'] + 1; $lock = $n >= LOGIN_MAX_FAILS;
        q('UPDATE quan_tri SET so_lan_sai = ?, tam_khoa_den = ' . ($lock ? 'NOW() + INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE' : 'NULL') . ' WHERE id = ?', [$lock ? 0 : $n, $a['id']]);
        audit('Đăng nhập sai', $user, null, null);
        if ($lock) $error = 'Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau ' . LOGIN_LOCK_MINUTES . ' phút.';
    }
}
?>
<!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Đăng nhập – <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>"></head>
<body><main class="content" style="max-width:420px;margin:12vh auto 0">
<h1 style="margin-bottom:0"><?= e(APP_NAME) ?></h1><p class="note" style="margin-top:2px"><em><?= e(APP_SLOGAN) ?></em></p><p class="note">Trang vận hành dịch vụ cho nhiều trung tâm.</p><?= flash_html() ?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form" style="grid-template-columns:1fr"><?= csrf_field() ?>
<?= input_field('username', 'Tên đăng nhập', $user, ['required' => true, 'attrs' => ' autocomplete="username"']) ?>
<?= input_field('password', 'Mật khẩu', '', ['type' => 'password', 'required' => true, 'attrs' => ' autocomplete="current-password"']) ?>
<div><button class="btn" type="submit">Đăng nhập</button></div></form><p class="note">Trung tâm mới? <a href="<?= e(url('gioithieu.php')) ?>">Xem các gói dịch vụ và đăng ký</a></p></main></body></html>
