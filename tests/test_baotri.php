<?php
$db = fresh_db('bt'); $e = env_file('bt', ['DB_NAME' => $db]);
run_php(ROOT . '/database/migrate.php', [], $e);
$base = serve($e);
return [
    'bảo trì: trang trả 503, kiểm tra sức khỏe vẫn trả lời' => function () use ($base) {
        $w = new Web($base); eq(200, $w->get('login.php')->code);
        $w->get('suckhoe.php'); eq(200, $w->code); $j = json_decode($w->body, true); eq(true, $j['ok']); eq('dev', $j['phien_ban']); ok($j['csdl'] >= 1);
        touch(TMP . '/bt/bao_tri');
        $w->get('login.php'); eq(503, $w->code); has('Đang bảo trì', $w->body); ok(preg_grep('/^Retry-After:/i', $w->head));
        eq(200, $w->get('suckhoe.php')->code);
        unlink(TMP . '/bt/bao_tri'); eq(200, $w->get('login.php')->code);
    },
    'database hỏng: sức khỏe 503, không lộ chi tiết' => function () {
        $w = new Web(serve(env_file('bt2', ['DB_NAME' => 'khong_co_db', 'APP_DEBUG' => '0'])));
        $w->get('suckhoe.php'); eq(503, $w->code); lacks('khong_co_db', $w->body);
        $w->get('login.php'); $w->post('login.php', ['username' => 'a', 'password' => 'b']); eq(500, $w->code); lacks('SQLSTATE', $w->body);
    },
    'cookie phiên tách theo khách' => function () use ($base) {
        $w = new Web($base); $w->get('login.php'); ok(preg_grep('/Set-Cookie: SONGKASESS_bt=/i', $w->head)); ok(is_dir(TMP . '/bt/sessions'));
    },
];
