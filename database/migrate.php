<?php
// Đưa cấu trúc CSDL của khách lên phiên bản mới nhất:  php database/migrate.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/migrate.php';
$pdo = db_connect(true);
$ran = migrate($pdo);
echo $ran ? 'Đã chạy: ' . implode(', ', $ran) : 'Cấu trúc dữ liệu đã mới nhất', ' (phiên bản ', schema_version($pdo), ")\n";
