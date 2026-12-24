<?php
// Cập nhật database/du_lieu.sql từ CSDL hiện tại trước khi nén dự án gửi sang máy khác.
// Chạy:  C:\xampp\php\php.exe database\dong_goi.php
declare(strict_types=1);
// Chỉ chạy bằng dòng lệnh; nạp cấu hình, kết nối CSDL rồi ghi bản dữ liệu đóng gói
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
date_default_timezone_set(APP_TZ);
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/backup.php';
echo 'Đã ghi database/du_lieu.sql (' . number_format(snapshot_write() / 1024, 0, ',', '.') . " KB)\n";
