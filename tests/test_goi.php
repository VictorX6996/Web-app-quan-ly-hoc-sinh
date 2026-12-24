<?php
// Gói phát hành và cú pháp script.
require __DIR__ . '/bash_lib.php';
return [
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
