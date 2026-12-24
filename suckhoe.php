<?php
// Kiểm tra sức khỏe cho trang quản trị và script cập nhật: 200 khi vào được CSDL, 503 khi không.
// Vẫn trả lời trong lúc bảo trì; không in chi tiết lỗi.
define('APP_ROOT', __DIR__);
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/migrate.php';
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $csdl = schema_version(db_connect(true));
    $ok = $csdl === migration_latest();
} catch (Throwable) {
    $csdl = 0; $ok = false;
}
http_response_code($ok ? 200 : 503);
echo json_encode(['ok' => $ok, 'phien_ban' => APP_VERSION, 'csdl' => $csdl]);
