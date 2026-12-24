<?php
// Gửi nhịp tim về web quản trị (cron mỗi 5 phút trên máy khách): phiên bản, cấu trúc CSDL, dung lượng ổ đĩa.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
define('APP_ROOT', dirname(__DIR__));
foreach (['config/config.php', 'includes/db.php', 'includes/migrate.php', 'includes/dichvu.php'] as $f) require APP_ROOT . "/$f";
$tong = (int)disk_total_space(DATA_DIR);
$r = control_call('POST', 'nhiptim', ['phien_ban' => APP_VERSION, 'csdl' => schema_version(db_connect(true)), 'dia_tong' => $tong, 'dia_dung' => $tong - (int)disk_free_space(DATA_DIR)]);
if (empty($r['ok'])) { fwrite(STDERR, "Không gửi được nhịp tim.\n"); exit(1); }
