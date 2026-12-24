<?php
// Script cập nhật máy khách chạy thật bằng bash: gói hỏng, máy chết giữa chừng, không sao lưu được.
require __DIR__ . '/bash_lib.php';
return [
    'gói bị sửa: sai SHA-256 thì không đụng tới web' => function () use ($box) {
        [$h, $env, , $rel, $sh] = $box('sha'); $rel('1.1'); file_put_contents($env['PULL_FROM'] . '/songka-1.1.tar.gz', 'x', FILE_APPEND);
        [$c, $o] = $sh("bash '$h/current/deploy/capnhat.sh' 1.1", $env); ok($c !== 0); has('sai mã kiểm tra', $o); eq('1.0', basename(readlink("$h/current"))); ok(!is_dir("$h/releases/1.1"));
    },
    'lần trước chết giữa chừng: khôi phục bản sao lưu tốt trước khi cập nhật lại' => function () use ($box) {
        [$h, $env, $db, $rel, $sh] = $box('do'); $rel('1.1'); [, $o] = $sh("\"\$PHP\" '$h/current/database/saoluu_cli.php' tao", $env); $bk = trim($o); ok(is_file($bk), $o);
        file_put_contents("$h/dang_capnhat", "1.0\n$bk\n"); touch($env['DATA_DIR'] . '/bao_tri'); root_pdo($db)->exec('SET FOREIGN_KEY_CHECKS = 0; DELETE FROM hoc_sinh; DROP TABLE diem_danh');
        [$c, $o] = $sh("bash deploy/capnhat.sh 1.1", $env); eq(0, $c, $o); eq(6, (int)root_pdo($db)->query('SELECT COUNT(*) FROM hoc_sinh')->fetchColumn(), $o); ok(!is_file("$h/dang_capnhat")); ok(!is_file($env['DATA_DIR'] . '/bao_tri')); eq('1.1', basename(readlink("$h/current")));
    },
    'sao lưu không ra tệp: dừng, không đụng dữ liệu' => function () use ($box) {
        [$h, $env, $db, $rel, $sh] = $box('khongbk'); $rel('1.1', ['database/migrations/900_thu.sql' => "CREATE TABLE thu (id INT PRIMARY KEY);\n"]); file_put_contents("$h/releases/1.0/database/saoluu_cli.php", '<?php echo "Mất kết nối";');
        [$c, $o] = $sh("bash deploy/capnhat.sh 1.1", $env); ok($c !== 0, $o); eq([], root_pdo($db)->query("SHOW TABLES LIKE 'thu'")->fetchAll()); eq('1.0', basename(readlink("$h/current"))); ok(!is_file($env['DATA_DIR'] . '/bao_tri'), $o);
    },
];
