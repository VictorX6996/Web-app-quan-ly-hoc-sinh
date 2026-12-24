<?php
// Chạy test: php tests/run.php [tên...]   Mỗi tệp test một tiến trình, tối đa 4 tiến trình cùng lúc.
// Không có TEST_DB_HOST thì tự bật một MariaDB tạm bằng chương trình của XAMPP (cổng 3399, dữ liệu trong thư mục tạm, xóa khi xong).
declare(strict_types=1);
if (isset($argv[1]) && $argv[1] === '--one') {
    require __DIR__ . '/lib.php';
    $bad = 0;
    foreach (require $argv[2] as $name => $fn) {
        try { $fn(); echo "  ok   $name\n"; } catch (Throwable $e) { $bad++; echo "  LỖI  $name\n         " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n"; }
    }
    exit($bad ? 1 : 0);
}
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$up = function (int $port): bool { $c = @fsockopen('127.0.0.1', $port, $a, $b, 0.3); if ($c) fclose($c); return (bool)$c; };
$server = null;
if (!getenv('TEST_DB_HOST')) {
    $bin = (getenv('XAMPP_DIR') ?: 'C:/xampp') . '/mysql/bin';
    if (!$up(3399)) {
        $dir = str_replace('\\', '/', sys_get_temp_dir()) . '/songka_testdb_' . getmypid();
        $x = proc_open(["$bin/mariadb-install-db.exe", "--datadir=$dir"], [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pp);
        proc_close($x);
        $server = proc_open(["$bin/mysqld.exe", '--no-defaults', "--datadir=$dir", '--port=3399', '--bind-address=127.0.0.1', '--innodb-flush-log-at-trx-commit=0', '--console'],
            [1 => ['file', "$dir.log", 'w'], 2 => ['redirect', 1]], $pp);
        for ($i = 0; $i < 100 && !$up(3399); $i++) usleep(200000);
        if (!$up(3399)) { fwrite(STDERR, "Không bật được MariaDB thử:\n" . file_get_contents("$dir.log")); exit(2); }
    }
    foreach (['TEST_DB_HOST' => '127.0.0.1', 'TEST_DB_PORT' => '3399', 'TEST_DB_USER' => 'root', 'TEST_DB_PASS' => ''] as $k => $v) putenv("$k=$v");
}
$only = array_slice($argv, 1);
$files = array_values(array_filter(glob(__DIR__ . '/test_*.php'), fn($f) => !$only || array_filter($only, fn($o) => str_contains(basename($f), $o))));
$run = []; $fail = 0; $done = 0; $t0 = microtime(true);
while ($files || $run) {
    while ($files && count($run) < 4) {
        $f = array_shift($files); $o = tempnam(sys_get_temp_dir(), 'skt');
        $run[] = [$f, $o, proc_open([PHP_BINARY, __FILE__, '--one', $f], [1 => ['file', $o, 'w'], 2 => ['redirect', 1]], $pp), microtime(true)];
    }
    usleep(50000);
    foreach ($run as $i => [$f, $o, $p, $t]) {
        $s = proc_get_status($p); $slow = microtime(true) - $t > 110;
        if ($s['running'] && !$slow) continue;
        if ($slow) proc_terminate($p);
        echo basename($f) . sprintf(" (%.1fs)\n", microtime(true) - $t) . file_get_contents($o); @unlink($o);
        $done++; if ($slow || $s['exitcode'] !== 0) { $fail++; if ($slow) echo "  LỖI  quá giờ\n"; }
        unset($run[$i]);
    }
}
if ($server) {
    proc_close(proc_open(["$bin/mariadb-admin.exe", '--no-defaults', '-uroot', '-h127.0.0.1', '-P3399', 'shutdown'], [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pp));
    proc_close($server);
    $rm = function (string $d) use (&$rm) { foreach (array_diff(scandir($d), ['.', '..']) as $x) is_dir("$d/$x") ? $rm("$d/$x") : @unlink("$d/$x"); @rmdir($d); };
    $rm($dir); @unlink("$dir.log");
}
foreach (glob(sys_get_temp_dir() . '/songka_test_*') ?: [] as $d) if (is_dir($d) && filemtime($d) < time() - 3600) { foreach (glob("$d/*") as $x) @unlink($x); @rmdir($d); }
printf("%s: %d tệp, %d lỗi, %.1f giây\n", $fail ? 'HỎNG' : 'ĐẠT', $done, $fail, microtime(true) - $t0);
exit($fail ? 1 : 0);
