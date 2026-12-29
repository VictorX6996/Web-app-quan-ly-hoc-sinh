<?php
// Tiến trình nền của web quản trị: chạy hàng đợi, phát hành phiên bản, đo mức sử dụng, lập hóa đơn tháng.
// Chạy liên tục bằng systemd; --mot-vong: chạy hết việc đang có rồi thoát (dùng khi thử).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/config.php';
require APP_ROOT . '/includes/db.php';
foreach (['cloud', 'gia', 'khach', 'hoadon', 'hacap', 'thue', 'tacvu', 'phathanh'] as $f) require_once dirname(__DIR__) . "/lib/$f.php";
if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
// Chỉ một tiến trình được chạy: hai worker sẽ gọi Azure hai lần cho cùng một tác vụ
$lock = fopen(DATA_DIR . '/worker.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) { fwrite(STDERR, "Worker khác đang chạy.\n"); exit(1); }

/** Đo mức sử dụng mọi khách; một khách lỗi không ảnh hưởng khách khác. */
function measure(): void
{
    foreach (q_all("SELECT * FROM khach WHERE trang_thai = 'hoat_dong'") as $k) {
        try {
            $m = cloud()->metrics($k); $u = tenant_usage($k);
            q('INSERT IGNORE INTO so_lieu (khach_id, luc, vm_cpu, vm_ram, vm_dia, db_cpu, db_ram, db_luu_tru) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?)', [$k['id'], $m['vm_cpu'], $m['vm_ram'], $u['vm_dia'], $m['db_cpu'], $m['db_ram'], $m['db_luu_tru']]);
        } catch (Throwable $e) {
            fwrite(STDERR, date('c') . " đo {$k['ma']}: {$e->getMessage()}\n");
        }
    }
    q('DELETE FROM so_lieu WHERE luc < NOW() - INTERVAL 30 DAY');
}

$once = in_array('--mot-vong', $argv, true); $do = 0; $hd = 0;
for ($i = 0; ; $i++) {
    if (time() - $hd >= 3600) { invoice_monthly(); rent_sweep(); $hd = time(); }
    rollout_step();
    jobs_tick(cloud());
    if (time() - $do >= 300) { measure(); $do = time(); }
    if ($once) { if ($i >= 5) break; continue; }
    sleep(5);
}
