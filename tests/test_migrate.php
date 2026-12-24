<?php
$boot = '<?php define("APP_ROOT", ' . var_export(realpath(ROOT), true) . '); require APP_ROOT . "/config/config.php"; foreach (["db","backup","migrate"] as $f) require APP_ROOT . "/includes/$f.php"; ';
$newest = count(glob(ROOT . '/database/migrations/*.sql'));
return [
    'database trống: chạy đủ, lần hai không chạy lại' => function () use ($boot, $newest) {
        $e = env_file('m1', ['DB_NAME' => fresh_db('m1')]);
        [, $o] = run_php($boot . 'echo json_encode([migrate(db()), migrate(db()), schema_version(db())]);', [], $e);
        $r = json_decode($o, true); ok($r, $o);
        eq('001_goc.sql', $r[0][0]); eq([], $r[1]); eq($newest, $r[2]);
    },
    'schema.sql và 001_goc.sql có cùng cấu trúc bảng' => function () {
        $norm = fn($f) => preg_replace('/\s+/', ' ', trim(strstr(preg_replace('/^--.*$/m', '', file_get_contents(ROOT . $f)), 'CREATE TABLE hoc_sinh')));
        eq($norm('/database/schema.sql'), $norm('/database/migrations/001_goc.sql'));
    },
    'database cũ có dữ liệu: chỉ ghi nhận 001, dữ liệu giữ nguyên' => function () use ($boot, $newest) {
        $db = fresh_db('m2'); $e = env_file('m2', ['DB_NAME' => $db]);
        run_php($boot . 'migrate(db());', [], $e); load_seed($db);
        root_pdo($db)->exec('DROP TABLE phien_ban_csdl');
        [, $o] = run_php($boot . 'migrate(db()); echo schema_version(db()), "|", q_val("SELECT COUNT(*) FROM hoc_sinh");', [], $e);
        eq("$newest|6", $o);
    },
    'sao lưu rồi phục hồi giữ nguyên created_at và cột tự tính' => function () use ($boot) {
        $db = fresh_db('m3'); $e = env_file('m3', ['DB_NAME' => $db]); $p = root_pdo($db);
        run_php($boot . 'migrate(db());', [], $e); load_seed($db);
        $p->exec("UPDATE hoc_sinh SET created_at = '2025-01-02 03:04:05', updated_at = '2025-02-02 03:04:05'");
        $before = $p->query('SELECT COUNT(*) c, SUM(trung_binh) s FROM ket_qua')->fetch();
        [$c, $o] = run_php($boot . '$n = backup_create(); q("DELETE FROM nhat_ky"); backup_restore(BACKUP_DIR . "/$n", true); echo "xong";', [], $e); eq('xong', $o);
        eq(6, (int)$p->query("SELECT COUNT(*) FROM hoc_sinh WHERE created_at = '2025-01-02 03:04:05' AND updated_at = '2025-02-02 03:04:05'")->fetchColumn());
        eq($before, $p->query('SELECT COUNT(*) c, SUM(trung_binh) s FROM ket_qua')->fetch());
    },
    'phục hồi bản cũ rồi migrate: lên phiên bản mới nhất, bảng lạ bị xóa khi wipe' => function () use ($boot, $newest) {
        $db = fresh_db('m4'); $e = env_file('m4', ['DB_NAME' => $db]); $p = root_pdo($db);
        run_php($boot . 'migrate(db());', [], $e); load_seed($db);
        $p->exec('DROP TABLE phien_ban_csdl');
        [, $n] = run_php($boot . 'echo backup_create();', [], $e);
        $p->exec('CREATE TABLE bang_moi (id INT PRIMARY KEY)');
        [, $o] = run_php($boot . "backup_restore(BACKUP_DIR . '/$n', true); migrate(db()); echo schema_version(db());", [], $e);
        eq((string)$newest, $o); eq([], $p->query("SHOW TABLES LIKE 'bang_moi'")->fetchAll());
    },
    'dòng lệnh: migrate.php và tao_admin.php' => function () {
        $db = fresh_db('m5'); $e = env_file('m5', ['DB_NAME' => $db]);
        [$c, $o] = run_php(ROOT . '/database/migrate.php', [], $e); eq(0, $c, $o); has('001_goc.sql', $o);
        $h = password_hash('Tam12345xy', PASSWORD_DEFAULT);
        [$c, $o] = run_php(ROOT . '/database/tao_admin.php', ['admin', base64_encode($h)], $e); eq(0, $c, $o);
        $r = root_pdo($db)->query('SELECT ten_dang_nhap, vai_tro, phai_doi_mk, mat_khau FROM tai_khoan')->fetchAll();
        eq(1, count($r)); eq('admin', $r[0]['vai_tro']); eq(1, (int)$r[0]['phai_doi_mk']); ok(password_verify('Tam12345xy', $r[0]['mat_khau']));
        eq(0, (int)root_pdo($db)->query('SELECT COUNT(*) FROM hoc_sinh')->fetchColumn());
        [$c] = run_php(ROOT . '/database/tao_admin.php', ['admin', base64_encode($h)], $e); eq(0, $c, 'chạy lại không lỗi');
        eq(1, (int)root_pdo($db)->query('SELECT COUNT(*) FROM tai_khoan')->fetchColumn());
    },
    'mất kết nối database: lệnh sao lưu và phục hồi phải thoát khác 0' => function () {
        $e = env_file('matket', ['DB_NAME' => 'x', 'DB_PORT' => '1']); $f = TMP . '/gia.sql'; file_put_contents($f, "-- x\n");
        foreach ([['database/saoluu_cli.php', ['tao']], ['database/saoluu_cli.php', ['phuchoi', $f]], ['database/tao_admin.php', ['admin', base64_encode(password_hash('x', PASSWORD_DEFAULT))]]] as [$s, $a]) { [$c, $o] = run_php(ROOT . "/$s", $a, $e); ok($c !== 0, "$s: $o"); }
    },
    'tạo lại khách: mật khẩu tạm mới thay mật khẩu tạm cũ, nhưng không đè mật khẩu đã đổi' => function () {
        $db = fresh_db('tlai'); $e = env_file('tlai', ['DB_NAME' => $db]); run_php(ROOT . '/database/migrate.php', [], $e); $p = root_pdo($db);
        $set = fn($x) => run_php(ROOT . '/database/tao_admin.php', ['admin', base64_encode(password_hash($x, PASSWORD_DEFAULT))], $e); $is = fn($x) => password_verify($x, $p->query('SELECT mat_khau FROM tai_khoan')->fetchColumn());
        $set('mot'); ok($is('mot')); $set('hai'); ok($is('hai'), 'phải đổi sang mật khẩu vừa hiện'); $p->exec('UPDATE tai_khoan SET phai_doi_mk = 0'); $set('ba'); ok($is('hai'));
    },
];
