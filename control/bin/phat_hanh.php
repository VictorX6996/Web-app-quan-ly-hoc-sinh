<?php
// Phát hành phiên bản cho mọi khách:  php control/bin/phat_hanh.php <phiên bản> [--cho=<giây>]
// --cho: chờ worker cập nhật xong từng khách và in tiến độ; thoát 1 nếu đợt phát hành bị dừng.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/config.php';
require APP_ROOT . '/includes/db.php';
foreach (['cloud', 'gia', 'khach', 'hoadon', 'hacap', 'tacvu', 'phathanh'] as $f) require_once dirname(__DIR__) . "/lib/$f.php";
$v = $argv[1] ?? '';
rollout_start($v);
echo "Bắt đầu phát hành $v\n";
$wait = 0;
foreach ($argv as $a) if (preg_match('/^--cho=(\d+)$/', $a, $m)) $wait = (int)$m[1];
for ($end = time() + $wait; $wait; sleep(5)) {
    $r = q_one('SELECT * FROM phien_ban WHERE ma = ?', [$v]);
    if ($r['trang_thai'] === 'xong') { echo "Xong: mọi khách đang hoạt động đã ở $v\n"; exit(0); }
    if ($r['trang_thai'] === 'loi') { fwrite(STDERR, "Đợt phát hành dừng: {$r['ghi_chu']}\n"); exit(1); }
    if (time() > $end) { fwrite(STDERR, "Hết giờ chờ; đợt phát hành vẫn chạy tiếp, xem trang Phiên bản.\n"); exit(1); }
}
