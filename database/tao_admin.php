<?php
// Tạo tài khoản quản trị đầu tiên cho khách mới:  php database/tao_admin.php <tên đăng nhập> <base64 của password_hash>
// Chỉ nhận mật khẩu đã băm; tài khoản phải đổi mật khẩu ở lần đăng nhập đầu. Chạy lại khi tài khoản này chưa từng đổi mật khẩu thì đặt mật khẩu tạm mới; đã có người dùng thì không làm gì.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/db.php';
[, $user, $b64] = $argv + [null, '', ''];
$hash = (string)base64_decode($b64, true);
if (!preg_match('/^[a-z0-9_.]{3,50}$/', $user) || !password_get_info($hash)['algo']) { fwrite(STDERR, "Tham số không hợp lệ.\n"); exit(1); }
$all = q_all('SELECT ten_dang_nhap, phai_doi_mk FROM tai_khoan LIMIT 2');
if (count($all) === 1 && $all[0]['ten_dang_nhap'] === $user && $all[0]['phai_doi_mk']) {
    q('UPDATE tai_khoan SET mat_khau = ? WHERE ten_dang_nhap = ?', [$hash, $user]);
    echo "Đã đặt lại mật khẩu tạm của $user.\n";
    exit(0);
}
if ($all) { echo "Đã có tài khoản, bỏ qua.\n"; exit(0); }
q("INSERT INTO tai_khoan (ten_dang_nhap, mat_khau, ho_ten, vai_tro, phai_doi_mk) VALUES (?, ?, 'Quản trị viên', 'admin', 1)", [$user, $hash]);
echo "Đã tạo tài khoản $user.\n";
