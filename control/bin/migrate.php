<?php
// Đưa CSDL của web quản trị lên phiên bản mới nhất.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/config.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/migrate.php';
if (in_array('--tao-csdl', $argv, true)) db_connect(false)->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$ran = migrate(db(), 'khach');
echo $ran ? 'Đã chạy: ' . implode(', ', $ran) . "\n" : "CSDL quản trị đã mới nhất.\n";
