<?php
// Gói phát hành và script cập nhật thật (bash). Phần cập nhật cần Linux (liên kết tượng trưng, flock) nên chạy ở CI.
$bash = PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/Git/bin/bash.exe' : 'bash';
$sh = function (string $cmd, array $env = []) use ($bash) {
    $o = TMP . '/sh' . bin2hex(random_bytes(3));
    $p = proc_open([$bash, '-c', $cmd], [1 => ['file', $o, 'w'], 2 => ['redirect', 1]], $pp, ROOT, array_merge(getenv(), $env));
    return [proc_close($p), file_get_contents($o)];
};
$t = [
    'gói cho khách không chứa mã quản trị, hạ tầng, dữ liệu, bí mật' => function () use ($sh) {
        [$c, $o] = $sh('bash deploy/dong_goi.sh 0.0.1-test && tar -tzf dist/songka-0.0.1-test.tar.gz'); eq(0, $c, $o);
        foreach (['./control', './infra', './tests', './docs', './uploads', './backups', './exports', 'du_lieu', 'seed.sql', 'schema.sql', 'tai_khoan_thu', '.git', '.env', 'caidat_'] as $x) lacks($x, $o);
        foreach (['./VERSION', './admin/goidichvu.php', './database/migrations/001_goc.sql', './deploy/capnhat.sh', './config/.htaccess', './suckhoe.php'] as $x) has($x, $o);
        [, $o] = $sh('tar -tzf dist/songka-quantri-0.0.1-test.tar.gz'); has('./control/bin/worker.php', $o); foreach (['./uploads', 'du_lieu', './admin/'] as $x) lacks($x, $o);
        $sh('rm -f dist/*0.0.1-test*');
    },
    'mọi script bash đúng cú pháp, xuống dòng kiểu Unix' => function () use ($sh) {
        foreach (glob(ROOT . '/deploy/*.sh') as $f) { [$c, $o] = $sh('bash -n deploy/' . basename($f)); eq(0, $c, $o); lacks("\r", file_get_contents($f)); }
    },
];
if (PHP_OS_FAMILY === 'Windows') return $t;

/** Dựng máy khách giả: cài bản 1, trả về [thư mục, env, web]. */
$box = function (string $name) use ($sh): array {
    $db = fresh_db($name); $e = env_file($name, ['DB_NAME' => $db]); $h = TMP . "/home_$name"; $d = TMP . "/dist_$name"; mkdir("$h/releases", 0777, true); mkdir($d);
    $port = (function () { $s = stream_socket_server('tcp://127.0.0.1:0'); $p = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s); return $p; })();
    $env = ['SONGKA_HOME' => $h, 'DATA_DIR' => TMP . "/$name", 'PULL_FROM' => realpath($d), 'RUN_AS' => '', 'RELOAD' => 'true', 'PHP' => PHP_BINARY, 'SONGKA_ENV_FILE' => $e, 'HEALTH' => "http://127.0.0.1:$port", 'HEALTH_WAIT' => '0.2', 'DRAIN' => '0', 'PULL_ENV' => '/khong/co'];
    $GLOBALS['release'] = $rel = function (string $v, array $files = []) use ($sh, $d) {
        [$c, $o] = $sh("bash deploy/dong_goi.sh $v && mv dist/songka-$v.tar.gz* '$d/' && rm -f dist/*$v*"); eq(0, $c, $o);
        if ($files) {
            $x = "$d/x"; mkdir($x); $sh("tar -xzf '$d/songka-$v.tar.gz' -C '$x'");
            foreach ($files as $f => $txt) file_put_contents("$x/$f", $txt);
            [$c, $o] = $sh("tar -czf '$d/songka-$v.tar.gz' -C '$x' . && rm -rf '$x' && cd '$d' && sha256sum songka-$v.tar.gz > songka-$v.tar.gz.sha256"); eq(0, $c, $o);
        }
    };
    // Máy chủ PHP đọc qua liên kết current như Apache
    $p = proc_open(['bash', '-c', "while [ ! -e '$h/current/index.php' ]; do sleep 0.1; done; exec '" . PHP_BINARY . "' -d opcache.enable_cli=0 -d realpath_cache_size=0 -S 127.0.0.1:$port -t '$h/current'"], [1 => ['file', '/dev/null', 'w'], 2 => ['redirect', 1]], $pp, null, array_merge(getenv(), $env));
    register_shutdown_function(fn() => proc_terminate($p));
    $rel('1.0'); [$c, $o] = $sh("bash deploy/capnhat.sh 1.0", $env); eq(0, $c, $o); load_seed($db);
    return [$h, $env, $db, $rel, $sh];
};
return $t + [
    'cập nhật thành công: đổi mã, chạy migration, hết bảo trì' => function () use ($box) {
        [$h, $env, $db, $rel, $sh] = $box('up'); $rel('1.1', ['database/migrations/900_thu.sql' => "CREATE TABLE thu (id INT PRIMARY KEY);\n"]);
        [$c, $o] = $sh("bash '$h/current/deploy/capnhat.sh' 1.1", $env); eq(0, $c, $o); eq('1.1', basename(readlink("$h/current")));
        eq(6, (int)root_pdo($db)->query('SELECT COUNT(*) FROM hoc_sinh')->fetchColumn()); eq(0, (int)root_pdo($db)->query('SELECT COUNT(*) FROM thu')->fetchColumn()); ok(!is_file(TMP . '/up/bao_tri'));
    },
    'migration lỗi giữa chừng: về mã cũ, dữ liệu cũ, hết bảo trì, thoát khác 0' => function () use ($box) {
        [$h, $env, $db, $rel, $sh] = $box('hong'); $rel('1.1', ['database/migrations/900_thu.sql' => "DELETE FROM nhat_ky;\nUPDATE hoc_sinh SET ho_ten = 'HỎNG';\nCREATE TABLE do_dang (id INT PRIMARY KEY);\nLENH SAI;\n"]);
        [$c, $o] = $sh("bash '$h/current/deploy/capnhat.sh' 1.1", $env); ok($c !== 0, $o); eq('1.0', basename(readlink("$h/current")));
        $p = root_pdo($db); eq(0, (int)$p->query("SELECT COUNT(*) FROM hoc_sinh WHERE ho_ten = 'HỎNG'")->fetchColumn(), $o); eq(6, (int)$p->query('SELECT COUNT(*) FROM hoc_sinh')->fetchColumn()); eq([], $p->query("SHOW TABLES LIKE 'do_dang'")->fetchAll()); ok(!is_file(TMP . '/hong/bao_tri'));
    },
    'bản mới không chạy được: kiểm tra sức khỏe phát hiện và quay lui' => function () use ($box) {
        [$h, $env, , $rel, $sh] = $box('chet'); $rel('1.1', ['suckhoe.php' => '<?php loi cu phap']);
        [$c, $o] = $sh("bash '$h/current/deploy/capnhat.sh' 1.1", $env); ok($c !== 0, $o); eq('1.0', basename(readlink("$h/current"))); ok(!is_file(TMP . '/chet/bao_tri'));
    },
    'gói bị sửa: sai SHA-256 thì không đụng tới web' => function () use ($box) {
        [$h, $env, , $rel, $sh] = $box('sha'); $rel('1.1'); file_put_contents($env['PULL_FROM'] . '/songka-1.1.tar.gz', 'x', FILE_APPEND);
        [$c, $o] = $sh("bash '$h/current/deploy/capnhat.sh' 1.1", $env); ok($c !== 0); has('sai mã kiểm tra', $o); eq('1.0', basename(readlink("$h/current"))); ok(!is_dir("$h/releases/1.1"));
    },
];
