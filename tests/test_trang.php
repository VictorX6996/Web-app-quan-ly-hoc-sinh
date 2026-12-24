<?php
// Mở mọi trang của từng vai trò ở chế độ SaaS với dữ liệu mẫu; chạy trên cả MySQL 8.4 và MariaDB ở CI.
$db = fresh_db('trang'); $e = env_file('trang', ['DB_NAME' => $db]);
run_php(ROOT . '/database/migrate.php', [], $e); load_seed($db);
$base = serve($e);
$clean = function (Web $w, string $p) {
    eq(200, $w->code, "$p: " . mb_substr(strip_tags($w->body), 0, 300));
    foreach (['Fatal error', 'Warning:', 'Deprecated:', 'Notice:', 'SQLSTATE'] as $x) lacks($x, $w->body);
};
$pages = [
    'admin' => ['admin/index.php', 'admin/khoahoc.php', 'admin/lop.php', 'admin/lop.php?id=1', 'admin/xeplop.php', 'admin/taikhoan.php', 'admin/nhaptk.php', 'admin/nhatky.php', 'admin/xuat.php', 'admin/saoluu.php', 'hoso.php'],
    'gv_chau' => ['giaovien/index.php', 'giaovien/diemdanh.php', 'giaovien/diem.php', 'giaovien/baigiang.php', 'giaovien/xuat.php', 'giaovien/hocsinh.php?id=1', 'hoso.php'],
    'hs0412' => ['hocsinh/index.php', 'hocsinh/lich.php', 'hocsinh/ketqua.php', 'hocsinh/baigiang.php', 'hocsinh/baitap.php', 'hoso.php'],
];
$t = [];
foreach ($pages as $who => $list) $t["$who mở được mọi trang"] = function () use ($who, $list, $base, $clean) {
    $w = new Web($base); $w->login($who, 'songka@123'); lacks('name="password"', $w->body);
    foreach ($list as $p) $clean($w->get($p), $p);
};
return $t + [
    'phục hồi bản sao lưu và đóng gói dự án bị chặn' => function () use ($base, $clean) {
        $w = new Web($base); $w->login('admin', 'songka@123'); $w->get('admin/saoluu.php');
        foreach (['zip', 'snapshot'] as $a) { $w->post('admin/saoluu.php', ['action' => $a]); eq(403, $w->code); $w->get('admin/saoluu.php'); }
        $clean($w->post('admin/saoluu.php', ['action' => 'backup']), 'sao lưu'); has('Đã sao lưu', $w->body);
        preg_match('/songka_\d+_\d+\.sql/', $w->body, $m);
        $clean($w->post('admin/saoluu.php', ['action' => 'restore', 'ten' => $m[0], 'xac_nhan' => '1']), 'phục hồi'); has('Đã phục hồi', $w->body);
    },
    'thêm phòng, xóa phòng chưa dùng, không xóa phòng đang dùng' => function () use ($base, $db) {
        $w = new Web($base); $w->login('admin', 'songka@123'); $w->get('admin/khoahoc.php');
        $w->post('admin/khoahoc.php', ['action' => 'add_ph', 'ten' => 'P.999', 'suc_chua' => '12']); has('P.999', $w->body);
        $p = root_pdo($db); $id = $p->query("SELECT id FROM phong_hoc WHERE ten = 'P.999'")->fetchColumn(); ok($id);
        $w->post('admin/khoahoc.php', ['action' => 'del_ph', 'id' => (string)$id]); eq(0, (int)$p->query("SELECT COUNT(*) FROM phong_hoc WHERE ten='P.999'")->fetchColumn());
        $used = $p->query('SELECT phong_hoc_id FROM buoi_hoc LIMIT 1')->fetchColumn();
        $w->post('admin/khoahoc.php', ['action' => 'del_ph', 'id' => (string)$used]); has('đang được dùng', $w->body);
    },
];
