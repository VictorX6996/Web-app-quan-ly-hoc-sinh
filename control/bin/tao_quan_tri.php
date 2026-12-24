<?php
// Tạo hoặc đặt lại mật khẩu người vận hành:  php control/bin/tao_quan_tri.php <tên>
// Mật khẩu đọc từ bàn phím (hoặc stdin) để không nằm trong lịch sử lệnh.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/config.php';
require APP_ROOT . '/includes/db.php';
$ten = $argv[1] ?? '';
if (!preg_match('/^[a-z0-9_.]{3,50}$/', $ten)) { fwrite(STDERR, "Cách dùng: php control/bin/tao_quan_tri.php <tên đăng nhập>\n"); exit(1); }
fwrite(STDERR, "Mật khẩu (ít nhất 10 ký tự): ");
$pw = rtrim((string)fgets(STDIN), "\r\n");
if (mb_strlen($pw) < 10) { fwrite(STDERR, "Mật khẩu quá ngắn.\n"); exit(1); }
q('INSERT INTO quan_tri (ten_dang_nhap, mat_khau) VALUES (?, ?) ON DUPLICATE KEY UPDATE mat_khau = VALUES(mat_khau), so_lan_sai = 0, tam_khoa_den = NULL', [$ten, password_hash($pw, PASSWORD_DEFAULT)]);
echo "Đã lưu tài khoản $ten.\n";
