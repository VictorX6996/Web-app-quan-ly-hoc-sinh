<?php
// Sao lưu / phục hồi bằng dòng lệnh, dùng khi cập nhật phiên bản:
//   php database/saoluu_cli.php tao              -> in đường dẫn bản sao lưu
//   php database/saoluu_cli.php phuchoi <tệp>    -> xóa mọi bảng rồi phục hồi đúng bản đó
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
define('APP_ROOT', dirname(__DIR__));
foreach (['config/config.php', 'includes/db.php', 'includes/backup.php'] as $f) require APP_ROOT . "/$f";
date_default_timezone_set(APP_TZ);
if (($argv[1] ?? '') === 'tao') {
    $name = backup_create('truoc_cap_nhat');
    if ($err = backup_validate(BACKUP_DIR . "/$name")) { fwrite(STDERR, "$err\n"); exit(1); }
    // Chỉ giữ 3 bản tự tạo gần nhất, không đụng bản do người dùng tạo
    $old = glob(BACKUP_DIR . '/songka_*_truoc_cap_nhat.sql') ?: [];
    sort($old);
    foreach (array_slice($old, 0, -3) as $f) unlink($f);
    echo BACKUP_DIR . "/$name\n";
} elseif (($argv[1] ?? '') === 'phuchoi' && is_file($argv[2] ?? '')) {
    echo backup_restore($argv[2], true), " câu lệnh\n";
} else {
    fwrite(STDERR, "Cách dùng: php database/saoluu_cli.php tao | phuchoi <tệp>\n");
    exit(1);
}
