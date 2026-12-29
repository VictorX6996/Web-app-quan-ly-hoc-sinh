<?php
// Chạy thử trên một máy: mỗi khách có database + tài khoản MySQL + thư mục dữ liệu riêng THẬT;
// mức CPU/RAM/dung lượng chỉ ghi nhận, không đổi được phần cứng của máy này.
final class LocalCloud implements Cloud
{
    private function dbName(array $k): string { return env('DB_PREFIX', 'songka_kh_') . $k['ma']; }
    public function dir(array $k): string { return DATA_DIR . '/khach/' . $k['ma']; }
    public function url(array $k): string { return 'http://localhost:' . (8100 + $k['id']); }

    public function create(array $k, array $s): ?string
    {
        $db = $this->dbName($k); $user = "sk_$db"; $pdo = db_connect(false); $pw = $pdo->quote($s['db_app_pass']);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        foreach (['%', 'localhost'] as $h) {
            $pdo->exec("CREATE USER IF NOT EXISTS '$user'@'$h' IDENTIFIED BY $pw");
            $pdo->exec("ALTER USER '$user'@'$h' IDENTIFIED BY $pw");
            // Dấu _ trong GRANT là ký tự đại diện: phải thoát để không cấp nhầm sang database khác
            $pdo->exec('GRANT ALL ON `' . str_replace('_', '\\_', $db) . "`.* TO '$user'@'$h'");
        }
        $dir = $this->dir($k);
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        file_put_contents("$dir/app.env", implode("\n", ['SAAS_MODE=1', "TENANT_CODE={$k['ma']}", "APP_NAME=\"{$k['ten']}\"", 'DB_HOST=' . DB_HOST, 'DB_PORT=' . DB_PORT,
            "DB_NAME=$db", "DB_USER=$user", "DB_PASS={$s['db_app_pass']}", "DATA_DIR=$dir", 'CONTROL_URL=' . CONTROL_URL, "CONTROL_TOKEN={$s['token']}"]) . "\n");
        $this->php($k, ['database/migrate.php']);
        $this->php($k, ['database/tao_admin.php', 'admin', base64_encode($s['admin_hash'])]);
        return null;
    }

    /** Chạy một lệnh PHP của web khách với cấu hình của khách đó. */
    private function php(array $k, array $args): void
    {
        $out = tempnam(sys_get_temp_dir(), 'skl');
        $args[0] = APP_ROOT . '/' . $args[0];
        $p = proc_open([PHP_BINARY, ...$args], [1 => ['file', $out, 'w'], 2 => ['redirect', 1]], $pipes, APP_ROOT, array_merge(getenv(), ['SONGKA_ENV_FILE' => $this->dir($k) . '/app.env']));
        $code = proc_close($p); $txt = (string)file_get_contents($out); unlink($out);
        if ($code !== 0) throw new RuntimeException("Lệnh {$args[0]} lỗi: " . mb_substr($txt, 0, 500));
    }

    public function resizeVm(array $k, string $ma): ?string { return null; }
    public function resizeDb(array $k, string $ma): ?string { return null; }
    public function growStorage(array $k, int $gb): ?string { return null; }
    public function suspend(array $k): ?string { touch($this->dir($k) . '/bao_tri'); return null; }
    public function resume(array $k): ?string { @unlink($this->dir($k) . '/bao_tri'); return null; }
    public function destroy(array $k): ?string
    {
        $db = $this->dbName($k); $pdo = db_connect(false);
        $pdo->exec("DROP DATABASE IF EXISTS `$db`");
        $pdo->exec("DROP USER IF EXISTS 'sk_$db'@'%', 'sk_$db'@'localhost'");
        $rm = function (string $d) use (&$rm) { foreach (array_diff(scandir($d), ['.', '..']) as $x) is_dir("$d/$x") && !is_link("$d/$x") ? $rm("$d/$x") : unlink("$d/$x"); rmdir($d); };
        // Mã khách được kiểm tra khi tạo; kiểm tra lại để không xóa nhầm thư mục khác
        if (preg_match('/^[a-z][a-z0-9]{1,19}$/', $k['ma']) && is_dir($this->dir($k))) $rm($this->dir($k));
        return null;
    }
    public function deploy(array $k, string $v): ?string { $this->php($k, ['database/migrate.php']); return null; }
    public function poll(string $op): bool { return true; }
    public function capacity(array $k, string $loai, string $ma): ?string { return null; }

    public function metrics(array $k): array
    {
        $b = (float)q_val('SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = ?', [$this->dbName($k)]);
        $gb = prices('luu_tru')[$k['luu_tru_ma']]['gb'] ?? 20;
        // CPU, RAM không đo riêng theo khách trên một máy: để trống thay vì bịa số
        return ['vm_cpu' => null, 'vm_ram' => null, 'db_cpu' => null, 'db_ram' => null, 'db_luu_tru' => round($b * 100 / ($gb * 1024 ** 3), 1)];
    }
}
