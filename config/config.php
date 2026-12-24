<?php
// Cấu hình chung.
// - Chạy XAMPP một trung tâm: sửa giá trị mặc định (tham số thứ hai) bên dưới nếu cần.
// - Chạy SaaS: mỗi máy chủ khách có tệp /etc/songka/app.env (hoặc tệp chỉ bởi SONGKA_ENV_FILE), mã nguồn dùng chung.
require_once __DIR__ . '/../includes/env.php';
env_load(getenv('SONGKA_ENV_FILE') ?: '/etc/songka/app.env');

// Chế độ SaaS: không tự nạp dữ liệu Song Ka, không tải mã nguồn, có trang Gói dịch vụ
define('SAAS_MODE', env('SAAS_MODE') === '1');
define('TENANT_CODE', env('TENANT_CODE', ''));

// Kết nối MySQL
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int)env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'songka_edu'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));                 // XAMPP mặc định để trống
define('DB_SSL_CA', env('DB_SSL_CA', ''));             // Azure MySQL: /etc/ssl/certs/ca-certificates.crt

// Nơi chứa tệp tải lên, bản sao lưu, tệp Excel, phiên. SaaS đặt ngoài thư mục phiên bản để cập nhật không mất dữ liệu.
define('DATA_DIR', rtrim(env('DATA_DIR', APP_ROOT), '/\\'));
define('UPLOAD_DIR', DATA_DIR . '/uploads');
define('BACKUP_DIR', DATA_DIR . '/backups');
define('EXPORT_DIR', DATA_DIR . '/exports');

// Trang quản trị SaaS (xem gói, đặt nâng cấp)
define('CONTROL_URL', rtrim(env('CONTROL_URL', ''), '/'));
define('CONTROL_TOKEN', env('CONTROL_TOKEN', ''));

// Đường dẫn gốc của website. Để trống thì tự nhận theo thư mục.
// Ví dụ: '/WEB%20SONGKAEDU' hoặc '/songka'
define('BASE_URL', env('BASE_URL', ''));

// Tên hiển thị, múi giờ, phiên bản đang chạy
define('APP_NAME', env('APP_NAME', 'Song Ka Edu'));
const APP_TZ = 'Asia/Ho_Chi_Minh';
define('APP_VERSION', is_file(APP_ROOT . '/VERSION') ? trim((string)file_get_contents(APP_ROOT . '/VERSION')) : 'dev');

// Đăng nhập
const LOGIN_MAX_FAILS    = 5;       // sai liên tiếp bao nhiêu lần thì tạm khóa
const LOGIN_LOCK_MINUTES = 15;      // tạm khóa trong bao lâu
const SESSION_IDLE_MIN   = 60;      // không thao tác quá thời gian này sẽ phải đăng nhập lại

// Hiện lỗi PHP: mặc định bật trên máy phát triển, tắt khi chạy SaaS.
define('APP_DEBUG', env('APP_DEBUG', SAAS_MODE ? '0' : '1') === '1');
