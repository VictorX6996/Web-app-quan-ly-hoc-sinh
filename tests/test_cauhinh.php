<?php
$show = '<?php define("APP_ROOT", ' . var_export(realpath(ROOT), true) . '); require APP_ROOT . "/config/config.php";
echo json_encode([DB_NAME, UPLOAD_DIR === APP_ROOT . "/uploads", UPLOAD_DIR, SAAS_MODE, APP_NAME, APP_VERSION, DB_PORT]);';
return [
    'không có tệp môi trường: giữ cấu hình XAMPP' => function () use ($show) {
        [$c, $o] = run_php($show); eq(0, $c, $o);
        eq(['songka_edu', true, false, 'Song Ka Edu', 3306], [json_decode($o)[0], json_decode($o)[1], json_decode($o)[3], json_decode($o)[4], json_decode($o)[6]]);
    },
    'có tệp môi trường: theo từng khách' => function () use ($show) {
        [$c, $o] = run_php($show, [], env_file('k1', ['DB_NAME' => 'abc', 'APP_NAME' => '"Trung tâm A = B"', 'DB_PORT' => '3310'])); eq(0, $c, $o);
        eq(['abc', false, TMP . '/k1/uploads', true, 'Trung tâm A = B', 'dev', 3310], json_decode($o));
    },
    'SaaS với database trống: không nạp dữ liệu Song Ka' => function () {
        $db = fresh_db('trong');
        [$c, $o] = run_php('<?php define("APP_ROOT", ' . var_export(realpath(ROOT), true) . '); require APP_ROOT . "/config/config.php"; require APP_ROOT . "/includes/db.php"; try { q("SELECT 1 FROM tai_khoan"); } catch (PDOException $e) { echo "LOI"; }',
            [], env_file('k2', ['DB_NAME' => $db]));
        has('LOI', $o);
        eq([], root_pdo($db)->query('SHOW TABLES')->fetchAll());
    },
];
