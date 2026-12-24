<?php
// Nạp ở đầu mọi trang: cấu hình, CSDL, phiên làm việc, hàm tiện ích, phân quyền.
declare(strict_types=1);

// Thư mục gốc của dự án, dùng để ghép đường dẫn tệp
define('APP_ROOT', dirname(__DIR__));

// Nạp cấu hình (CSDL, múi giờ, giới hạn đăng nhập...)
require APP_ROOT . '/config/config.php';

// Múi giờ Việt Nam; hiện lỗi PHP khi bật chế độ chạy thử
date_default_timezone_set(APP_TZ);
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');

// Đang cập nhật phiên bản thì dừng ở trang bảo trì, chưa đụng tới CSDL
require APP_ROOT . '/includes/baotri.php';
maintenance_guard();

// Nạp các thư viện dùng chung của hệ thống
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/helpers.php';
require APP_ROOT . '/includes/auth.php';
require APP_ROOT . '/includes/layout.php';
require APP_ROOT . '/includes/form.php';
require APP_ROOT . '/includes/lop.php';
require APP_ROOT . '/includes/upload.php';

// Phiên làm việc: cookie chỉ HTTP, SameSite=Lax, không nhận ID phiên do client tự đặt.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('SONGKASESS' . (TENANT_CODE !== '' ? '_' . TENANT_CODE : ''));
// SaaS: mỗi khách một thư mục phiên riêng, tự dọn phiên cũ
if (SAAS_MODE) {
    if (!is_dir(DATA_DIR . '/sessions')) @mkdir(DATA_DIR . '/sessions', 0700, true);
    session_save_path(DATA_DIR . '/sessions');
    ini_set('session.gc_maxlifetime', (string)(SESSION_IDLE_MIN * 60 + 600));
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
}
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

// Header bảo mật: chặn nhúng trang vào iframe, chặn đoán kiểu tệp, giới hạn Referer
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if (SAAS_MODE) foreach ([UPLOAD_DIR, BACKUP_DIR, EXPORT_DIR] as $d) if (!is_dir($d)) @mkdir($d, 0750, true);
