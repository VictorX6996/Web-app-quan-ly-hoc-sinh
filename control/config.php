<?php
// Cấu hình web quản trị SaaS (chỉ chạy trên VM quản trị, không có trong gói phát hành cho khách).
// Tệp môi trường: /etc/songka/control.env hoặc SONGKA_ENV_FILE. Mẫu: control/control.env.mau
if (!defined('APP_ROOT')) define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/includes/env.php';
env_load(getenv('SONGKA_ENV_FILE') ?: '/etc/songka/control.env');

// SAAS_MODE để lớp CSDL dùng chung không bao giờ nạp dữ liệu Song Ka vào CSDL quản trị
const SAAS_MODE = true;
const TENANT_CODE = '';
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int)env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'songka_control'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_SSL_CA', env('DB_SSL_CA', ''));
define('DATA_DIR', rtrim(env('DATA_DIR', APP_ROOT . '/var/control'), '/\\'));
define('MIGRATION_DIR', APP_ROOT . '/control/migrations');
define('BASE_URL', env('BASE_URL', ''));
define('APP_DEBUG', env('APP_DEBUG', '0') === '1');
define('APP_VERSION', is_file(APP_ROOT . '/VERSION') ? trim((string)file_get_contents(APP_ROOT . '/VERSION')) : 'dev');
const APP_NAME = 'EduHub';
const APP_SLOGAN = 'Smarter Education Management';
const APP_TZ = 'Asia/Ho_Chi_Minh';
const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_MINUTES = 15;
const SESSION_IDLE_MIN = 30;

// Địa chỉ công khai của web quản trị (khách gọi API về đây)
define('CONTROL_URL', rtrim(env('CONTROL_URL', 'http://localhost:8100'), '/'));

// Tài khoản nhận tiền cho mã VietQR: BIN ngân hàng 6 số, số tài khoản, tên chủ tài khoản
define('NGAN_HANG_BIN', env('NGAN_HANG_BIN', ''));
define('NGAN_HANG_STK', env('NGAN_HANG_STK', ''));
define('NGAN_HANG_TEN', env('NGAN_HANG_TEN', ''));

// Nơi tạo máy cho khách: azure | local (local: database thật trên máy này, mức máy chỉ là mô phỏng)
define('CLOUD', env('CLOUD', 'local'));
date_default_timezone_set(APP_TZ);
