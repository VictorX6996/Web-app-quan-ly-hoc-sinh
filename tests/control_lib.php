<?php
// Nạp lõi web quản trị trong chính tiến trình test, với database trống riêng.
require_once ROOT . '/control/lib/cloud.php';
function control_boot(string $name): string
{
    $db = fresh_db($name);
    $env = env_file($name, ['DB_NAME' => $db, 'CLOUD' => 'gia', 'NGAN_HANG_BIN' => '970436', 'NGAN_HANG_STK' => '0123456789', 'NGAN_HANG_TEN' => 'SONG KA TEST']);
    putenv("SONGKA_ENV_FILE=$env");
    require_once ROOT . '/control/config.php';
    foreach (['db', 'migrate'] as $f) require_once APP_ROOT . "/includes/$f.php";
    foreach (['cloud', 'gia', 'khach', 'hoadon', 'hacap', 'thue', 'tacvu', 'phathanh', 'vietqr', 'qr'] as $f) require_once APP_ROOT . "/control/lib/$f.php";
    migrate(db(), 'khach');
    return $env;
}
/** Đám mây giả: ghi lại lời gọi, có thể bảo lỗi. */
final class FakeCloud implements Cloud
{
    public array $calls = []; public array $fail = []; public array $busy = []; public ?string $full = null;
    private function op(string $n, array $k, mixed $x = null): ?string
    {
        $this->calls[] = [$n, $k['ma'], $x];
        if (isset($this->fail[$n])) { $e = $this->fail[$n]; throw $e; }
        return "op:$n:{$k['ma']}";
    }
    public function url(array $k): string { return "https://{$k['ma']}.vd.test"; }
    public function create(array $k, array $s): ?string { return $this->op('create', $k); }
    public function resizeVm(array $k, string $ma): ?string { return $this->op('resizeVm', $k, $ma); }
    public function resizeDb(array $k, string $ma): ?string { return $this->op('resizeDb', $k, $ma); }
    public function growStorage(array $k, int $gb): ?string { return $this->op('growStorage', $k, $gb); }
    public function suspend(array $k): ?string { return $this->op('suspend', $k); }
    public function resume(array $k): ?string { return $this->op('resume', $k); }
    public function destroy(array $k): ?string { return $this->op('destroy', $k); }
    public function deploy(array $k, string $v): ?string { return $this->op('deploy', $k, $v); }
    public function poll(string $op): bool { if (isset($this->fail["poll:$op"])) throw $this->fail["poll:$op"]; return !in_array($op, $this->busy, true); }
    public function metrics(array $k): array { return ['vm_cpu' => 10.0, 'vm_ram' => 20.0, 'db_cpu' => 5.0, 'db_ram' => 30.0, 'db_luu_tru' => 40.0]; }
    public function capacity(array $k, string $loai, string $ma): ?string { return $this->full; }
}
/** Khách đang hoạt động, còn $days ngày trong kỳ. */
function make_tenant(string $ma, int $days = 30): array
{
    [$k] = tenant_create(['ma' => $ma, 'ten' => "Trung tâm $ma", 'khu_vuc' => 'eastasia', 'email' => '']);
    q("UPDATE khach SET trang_thai = 'hoat_dong', ky_den = CURDATE() + INTERVAL ? DAY WHERE id = ?", [$days, $k['id']]);
    return tenant_get($k['id']);
}
function admin_id(): int
{
    if (!$id = q_val('SELECT id FROM quan_tri LIMIT 1')) { q("INSERT INTO quan_tri (ten_dang_nhap, mat_khau) VALUES ('sa', ?)", [password_hash('Quantri123', PASSWORD_DEFAULT)]); $id = db()->lastInsertId(); }
    return (int)$id;
}
