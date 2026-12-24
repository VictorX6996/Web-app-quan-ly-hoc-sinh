<?php
// Script cập nhật máy khách chạy thật bằng bash: thành công, lỗi giữa chừng, quay lui.
require __DIR__ . '/bash_lib.php';
return [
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
];
