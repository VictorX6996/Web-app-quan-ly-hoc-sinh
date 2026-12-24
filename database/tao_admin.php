<?php
// Tạo tài khoản quản trị đầu tiên cho khách mới:  php database/tao_admin.php <tên đăng nhập> <base64 của password_hash>
// Chỉ nhận mật khẩu đã băm; tài khoản phải đổi mật khẩu ở lần đăng nhập đầu. Đã có tài khoản thì không làm gì.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/db.php';
[, $user, $b64] = $argv + [null, '', ''];
$hash = (string)base64_decode($b64, true);
if (!preg_match('/^[a-z0-9_.]{3,50}$/', $user) || !password_get_info($hash)['algo']) { fwrite(STDERR, "Tham số không hợp lệ.\n"); exit(1); }
if (q_val('SELECT COUNT(*) FROM tai_khoan') > 0) { echo "Đã có tài khoản, bỏ qua.\n"; exit(0); }
q("INSERT INTO tai_khoan (ten_dang_nhap, mat_khau, ho_ten, vai_tro, phai_doi_mk) VALUES (?, ?, 'Quản trị viên', 'admin', 1)", [$user, $hash]);
echo "Đã tạo tài khoản $user.\n";
