<?php
// Web quản trị + 2 khách thật trên máy (LocalCloud): tạo khách, cách ly, API, Gói dịch vụ, trả tiền, nâng cấp.
require __DIR__ . '/control_lib.php';
$env = control_boot('api');
$pre = 'skt_' . getmypid() . '_k_';
file_put_contents($env, "CLOUD=local\nDB_PREFIX=$pre\nLOCAL_DB_ADMIN=1\n", FILE_APPEND);
file_put_contents($env, preg_replace('/^CLOUD=gia\n/m', '', file_get_contents($env)));
foreach (['kh000001', 'kh000002'] as $m) register_shutdown_function(fn() => root_pdo()->exec("DROP DATABASE IF EXISTS `$pre$m`; DROP USER IF EXISTS 'sk_$pre$m'@'%', 'sk_$pre$m'@'localhost'"));
admin_id();
$ctl = serve($env, 'control');
file_put_contents($env, "CONTROL_URL=$ctl\n", FILE_APPEND);
$sa = new Web($ctl); $pw = [];
$tenv = fn(string $m) => TMP . "/api/khach/$m/app.env";
$tok = fn(string $m) => preg_match('/^CONTROL_TOKEN=(\w+)/m', file_get_contents($tenv($m)), $x) ? $x[1] : '';
$worker = function () use ($env) { [$c, $o] = run_php(ROOT . '/control/bin/worker.php', ['--mot-vong'], $env); eq(0, $c, $o); return $o; };
$api = function (string $method, string $p, ?string $t, ?array $d = null) use ($ctl) {
    $w = new Web($ctl); $w->go($method, "api/$p.php", $d === null ? null : json_encode($d), array_filter(['Content-Type: application/json', $t === null ? null : "Authorization: Bearer $t"]));
    return [$w->code, json_decode($w->body, true)];
};
return [
    'phải đăng nhập; sai 5 lần thì tạm khóa' => function () use ($sa, $ctl) {
        foreach (['index', 'khach', 'hoadon', 'gia', 'phienban'] as $p) { $w = new Web($ctl); $w->get("$p.php"); has('name="password"', $w->body); }
        $x = new Web($ctl); for ($i = 0; $i < 5; $i++) $x->login('sa', 'sai'); has('quá nhiều lần', $x->body);
        $x->login('sa', 'Quantri123'); has('quá nhiều lần', $x->body);
        q('UPDATE quan_tri SET tam_khoa_den = NULL'); $sa->login('sa', 'Quantri123'); has('Tổng quan', $sa->body);
    },
    'tạo 2 khách: mỗi khách một database và một tài khoản riêng, trống' => function () use ($sa, &$pw, $tenv, $worker, $pre) {
        foreach (['kh000001', 'kh000002'] as $m) {
            $sa->get('khach.php'); $sa->post('khach.php', ['action' => 'tao', 'ma' => $m, 'ten' => "Trung tâm $m", 'khu_vuc' => 'eastasia', 'email' => '']);
            ok(preg_match('/id="mk-tam">([^<]+)</', $sa->body, $x), 'phải hiện mật khẩu tạm: ' . mb_substr(strip_tags($sa->body), 0, 600)); $pw[$m] = html_entity_decode($x[1]);
            $sa->get('khach.php?ma=' . $m); lacks($pw[$m], $sa->body);
            eq(0, (int)root_pdo("$pre$m")->query('SELECT COUNT(*) FROM hoc_sinh')->fetchColumn());
        }
        $worker();
        $e = parse_ini_string(file_get_contents($tenv('kh000001')), false, INI_SCANNER_RAW);
        $p = root_pdo("{$pre}kh000001", $e['DB_USER'], $e['DB_PASS']); eq(1, (int)$p->query('SELECT COUNT(*) FROM tai_khoan')->fetchColumn());
        throws(PDOException::class, fn() => $p->query("SELECT * FROM `{$pre}kh000002`.tai_khoan"));
        foreach (q_all('SELECT * FROM tac_vu') as $j) { lacks($pw['kh000001'], json_encode($j)); lacks($e['DB_PASS'], json_encode($j)); }
    },
    'mã khách gửi lên không đúng dạng KH + 6 số thì máy chủ tự sinh mã khác' => function () use ($sa, $pre) {
        $sa->get('khach.php'); $sa->post('khach.php', ['action' => 'tao', 'ma' => 'tuychon', 'ten' => 'Trung tâm tự đặt mã', 'khu_vuc' => 'eastasia', 'email' => '']);
        eq(0, (int)q_val("SELECT COUNT(*) FROM khach WHERE ma = 'tuychon'"));
        $k = q_one("SELECT * FROM khach WHERE ten = 'Trung tâm tự đặt mã'"); ok(preg_match('/^kh\d{6}$/', $k['ma']), 'mã tự sinh');
        $db = $pre . $k['ma']; register_shutdown_function(fn() => root_pdo()->exec("DROP DATABASE IF EXISTS `$db`; DROP USER IF EXISTS 'sk_$db'@'%', 'sk_$db'@'localhost'"));
        q('DELETE FROM tac_vu WHERE khach_id = ?', [$k['id']]); q('DELETE FROM khach WHERE id = ?', [$k['id']]);
    },
    'API: thiếu hoặc sai token bị từ chối' => function () use ($api) {
        foreach ([null, 'abc', str_repeat('0', 64)] as $t) foreach (['trangthai' => 'GET', 'nangcap' => 'POST', 'hacap' => 'POST', 'nhiptim' => 'POST'] as $p => $m) eq(401, $api($m, $p, $t, $m === 'POST' ? [] : null)[0]);
    },
    'nhịp tim đầu tiên chuyển khách sang hoạt động' => function () use ($tenv) {
        eq('dang_tao', q_val("SELECT trang_thai FROM khach WHERE ma = 'kh000001'"));
        foreach (['kh000001', 'kh000002'] as $m) { [$c, $o] = run_php(ROOT . '/tools/nhiptim.php', [], $tenv($m)); eq(0, $c, $o); }
        $k = q_one("SELECT * FROM khach WHERE ma = 'kh000001'"); eq('hoat_dong', $k['trang_thai']); ok($k['dia_tong'] > 0); ok($k['csdl'] >= 1);
    },
    'token khách nào chỉ thấy và đặt được cho khách đó' => function () use ($api, $tok) {
        [$c, $r] = $api('GET', 'trangthai', $tok('kh000001')); eq(200, $c); eq('kh000001', $r['khach']['ma']); lacks('kh000002', json_encode($r)); lacks('token', json_encode($r));
        $kb = q_val("SELECT id FROM khach WHERE ma = 'kh000002'");
        [$c, $r] = $api('POST', 'nangcap', $tok('kh000001'), ['loai' => 'db', 'ma' => 'Standard_B2s', 'khach' => 'kh000002', 'khach_id' => $kb]); eq(200, $c, json_encode($r));
        eq(0, (int)q_val('SELECT COUNT(*) FROM hoa_don WHERE khach_id = ?', [$kb]));
        eq(422, $api('POST', 'nangcap', $tok('kh000002'), ['huy' => $r['hoa_don']['so']])[0], 'không hủy được hóa đơn của khách khác');
        eq(200, $api('POST', 'nangcap', $tok('kh000001'), ['huy' => $r['hoa_don']['so']])[0]);
        [$c, $r] = $api('POST', 'nangcap', $tok('kh000001'), ['loai' => 'db', 'ma' => 'x']); eq(422, $c); ok($r['loi']);
        eq(405, $api('GET', 'nangcap', $tok('kh000001'))[0]);
    },
    'trang Gói dịch vụ: đặt mua, QR, trả tiền, nâng cấp; khách kia không đổi' => function () use ($sa, &$pw, $tenv, $worker) {
        $w = new Web(serve($tenv('kh000001'))); $w->login('admin', $pw['kh000001']); has('Mật khẩu tạm', $w->body);
        $w->post('matkhau.php', ['mat_khau_cu' => $pw['kh000001'], 'mat_khau' => 'Moi12345', 'mat_khau2' => 'Moi12345']);
        $w->get('admin/goidichvu.php'); eq(200, $w->code); has('Gói dịch vụ', $w->body); has('2 vCPU · 1 GB RAM', $w->body); has('Nâng cấp', $w->body);
        $w->post('admin/goidichvu.php', ['action' => 'nang_cap', 'loai' => 'vm', 'ma' => 'Standard_B2als_v2']); has('data:image/svg+xml;base64,', $w->body); has('0123456789', $w->body); has('Chờ thanh toán', $w->body);
        $worker(); eq('Standard_B2ats_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000001'"));
        $h = q_one("SELECT * FROM hoa_don WHERE trang_thai = 'cho_tt'"); $sa->get('hoadon.php?id=' . $h['id']); has($h['so'], $sa->body); has('<svg', $sa->body);
        $sa->post('hoadon.php', ['action' => 'da_nhan', 'id' => $h['id']]); has('Đã xác nhận', $sa->body); $worker();
        eq('Standard_B2als_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000001'")); eq('Standard_B2ats_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000002'"));
        $w->get('admin/goidichvu.php'); has('2 vCPU · 4 GB RAM', $w->body); has('Đã nâng cấp', $w->body);
    },
    'hạ cấp từ trang khách: chỉ đổi khách được chọn, có ghi nhật ký' => function () use ($sa, $worker) {
        $id = q_val("SELECT id FROM khach WHERE ma = 'kh000001'"); $sa->get('khach.php?ma=kh000001'); has('Hạ cấp', $sa->body); has('value="Standard_B2ats_v2"', $sa->body);
        $sa->post('khach.php?ma=kh000001', ['action' => 'ha_cap', 'id' => $id, 'loai' => 'vm', 'ma' => 'Standard_B2als_v2']); has('thấp hơn', $sa->body);
        $sa->post('khach.php?ma=kh000001', ['action' => 'ha_cap', 'id' => $id, 'loai' => 'vm', 'ma' => 'Standard_B2ats_v2']); has('Hạ cấp tài nguyên', $sa->body); $worker();
        eq('Standard_B2ats_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000001'")); eq(1, (int)q_val("SELECT COUNT(*) FROM nhat_ky WHERE hanh_dong = 'Hạ cấp tài nguyên' AND doi_tuong = 'kh000001'"));
        // Tác vụ cũ hơn 20 dòng đầu vẫn xem được
        for ($i = 1; $i <= 45; $i++) q("INSERT INTO tac_vu (khach_id, loai, du_lieu, trang_thai, loi) VALUES (?, 'tam_khoa', '[]', 'xong', ?)", [$id, "nhat-ky-$i."]);
        $sa->get('khach.php?ma=kh000001'); has('Xem tác vụ cũ hơn', $sa->body); has('nhat-ky-45.', $sa->body); lacks('nhat-ky-25.', $sa->body);
        $sa->get('khach.php?ma=kh000001&tv=40'); has('nhat-ky-25.', $sa->body); lacks('nhat-ky-5.', $sa->body); has('Xem tác vụ cũ hơn', $sa->body);
        $sa->get('khach.php?ma=kh000001&tv=60'); has('nhat-ky-1.', $sa->body); lacks('Xem tác vụ cũ hơn', $sa->body);
        q("DELETE FROM tac_vu WHERE loi LIKE 'nhat-ky-%'");
        q("UPDATE khach SET vm_ma = 'Standard_B1s' WHERE ma = 'kh000002'"); $sa->get('khach.php?ma=kh000002'); has('mức thấp nhất', $sa->body); q("UPDATE khach SET vm_ma = 'Standard_B2ats_v2' WHERE ma = 'kh000002'");
    },
    'khách tự hạ cấp ở Gói dịch vụ: chỉ đổi chính mình' => function () use ($tenv, $worker, $api, $tok, $sa) {
        q("UPDATE khach SET vm_ma = 'Standard_B2als_v2'"); $kb = q_val("SELECT id FROM khach WHERE ma = 'kh000002'");
        eq(405, $api('GET', 'hacap', $tok('kh000001'))[0]); eq(422, $api('POST', 'hacap', $tok('kh000001'), ['loai' => ['x'], 'ma' => 'x'])[0]); eq(422, $api('POST', 'hacap', $tok('kh000001'), ['loai' => 'luu_tru', 'ma' => 'gb20'])[0]);
        $w = new Web(serve($tenv('kh000001'))); $w->login('admin', 'Moi12345'); $w->get('admin/goidichvu.php'); has('Hạ cấp', $w->body); has('value="Standard_B2ats_v2"', $w->body);
        $w->post('admin/goidichvu.php', ['action' => 'ha_cap', 'loai' => 'vm', 'ma' => 'Standard_B2ats_v2', 'khach_id' => $kb]); has('Đã nhận yêu cầu hạ cấp', $w->body); has('Đang hạ cấp', $w->body);
        $worker(); $w->get('admin/goidichvu.php'); lacks('Đang hạ cấp', $w->body); has('2 vCPU · 1 GB RAM', $w->body);
        eq('Standard_B2ats_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000001'")); eq('Standard_B2als_v2', q_val("SELECT vm_ma FROM khach WHERE ma = 'kh000002'"));
        eq(1, (int)q_val("SELECT COUNT(*) FROM nhat_ky WHERE hanh_dong = 'Khách đặt hạ cấp' AND doi_tuong = 'kh000001'")); q("UPDATE khach SET vm_ma = 'Standard_B2ats_v2'");
    },
    'web quản trị tắt: khách vẫn dùng bình thường, chỉ trang gói báo lỗi' => function () use ($tenv) {
        $f = TMP . '/tat.env'; file_put_contents($f, preg_replace('/^CONTROL_URL=.*$/m', 'CONTROL_URL=http://127.0.0.1:9', file_get_contents($tenv('kh000001'))));
        $w = new Web(serve($f)); $w->login('admin', 'Moi12345'); eq(200, $w->get('admin/index.php')->code); has('Gói dịch vụ', $w->body);
        eq(200, $w->get('admin/goidichvu.php')->code); has('Chưa kết nối được', $w->body);
        [$c] = run_php(ROOT . '/tools/nhiptim.php', [], $f); eq(1, $c);
    },
    'giáo viên không vào được trang Gói dịch vụ' => function () use ($tenv, $pre) {
        $p = root_pdo("{$pre}kh000001"); $p->exec("INSERT INTO giao_vien (ma, ho_ten, dien_thoai) VALUES ('GV-1', 'A', '09')");
        $p->prepare("INSERT INTO tai_khoan (ten_dang_nhap, mat_khau, ho_ten, vai_tro, giao_vien_id) VALUES ('gv1', ?, 'A', 'giaovien', 1)")->execute([password_hash('Gv123456', PASSWORD_DEFAULT)]);
        $w = new Web(serve($tenv('kh000001'))); $w->login('gv1', 'Gv123456'); lacks('Gói dịch vụ', $w->body); eq(403, $w->get('admin/goidichvu.php')->code);
    },
    'trang giới thiệu: công khai, đăng ký chỉ tạo yêu cầu, người vận hành duyệt thành khách mã KH ngẫu nhiên' => function () use ($sa, $ctl, $pre) {
        $n = (int)q_val('SELECT COUNT(*) FROM khach');
        $w = new Web($ctl); $w->get('gioithieu.php'); eq(200, $w->code); has('Cơ bản', $w->body); has('Tiêu chuẩn', $w->body); has('Cao cấp', $w->body); has('900.000', $w->body);
        $w->get('gioithieu.php?goi=tieu_chuan&khu_vuc=eastasia'); has('Đăng ký gói Tiêu chuẩn', $w->body); lacks('<select', $w->body); has('name="khu_vuc" value="eastasia"', $w->body);
        $d = ['goi' => 'tieu_chuan', 'khu_vuc' => 'eastasia', 'ten' => 'Trung tâm Mới', 'dien_thoai' => '0900000000', 'email' => ''];
        $w->post('gioithieu.php?goi=tieu_chuan', ['dien_thoai' => 'abc'] + $d); has('Số điện thoại chưa đúng', $w->body);
        $w->post('gioithieu.php?goi=tieu_chuan', ['website' => 'x'] + $d); eq(0, (int)q_val('SELECT COUNT(*) FROM dang_ky'), 'ô bẫy');
        $w->post('gioithieu.php?goi=tieu_chuan', $d); has('Đã nhận đăng ký', $w->body); eq($n, (int)q_val('SELECT COUNT(*) FROM khach'), 'không tự tạo máy');
        $id = (int)q_val('SELECT id FROM dang_ky');
        $x = new Web($ctl); $x->get('dangky.php'); has('name="password"', $x->body);
        $sa->get('dangky.php'); has('Trung tâm Mới', $sa->body);
        $sa->get('khach.php?dk=' . $id); has('value="Trung tâm Mới"', $sa->body); ok(preg_match('/name="ma"[^>]*value="(KH\d{6})"/', $sa->body, $m), 'mã ngẫu nhiên');
        $sa->post('khach.php?dk=' . $id, ['action' => 'tao', 'ma' => $m[1], 'ten' => 'Trung tâm Mới', 'khu_vuc' => 'eastasia', 'goi' => 'tieu_chuan', 'email' => '']);
        $k = q_one('SELECT * FROM khach WHERE ma = ?', [strtolower($m[1])]); ok($k, 'đã tạo khách');
        $db = $pre . $k['ma']; register_shutdown_function(fn() => root_pdo()->exec("DROP DATABASE IF EXISTS `$db`; DROP USER IF EXISTS 'sk_$db'@'%', 'sk_$db'@'localhost'"));
        eq(['Standard_B2als_v2', 'Standard_B2s', 'gb32'], [$k['vm_ma'], $k['db_ma'], $k['luu_tru_ma']]);
        eq('da_tao', q_val('SELECT trang_thai FROM dang_ky WHERE id = ?', [$id]));
        for ($i = 0; $i < 6; $i++) $w->post('gioithieu.php?goi=tieu_chuan', $d); has('quá nhiều đăng ký', $w->body); eq(5, (int)q_val('SELECT COUNT(*) FROM dang_ky'));
    },
    'tự chọn cấu hình ở trang giới thiệu: tính đúng giá, từ chối mức ngừng bán, duyệt thành khách đúng ba mức' => function () use ($sa, $ctl, $pre) {
        q('DELETE FROM dang_ky');
        $w = new Web($ctl); $w->get('gioithieu.php'); has('Tùy chỉnh cấu hình', $w->body); lacks('Standard_B2as_v2', $w->body); // mức đã ngừng bán
        $chon = 'goi=tuy_chinh&vm=Standard_B4as_v2&db=Standard_B1ms&luu_tru=gb128&khu_vuc=eastasia';
        $gia = money(prices('vm')['Standard_B4as_v2']['gia_thang'] + prices('db')['Standard_B1ms']['gia_thang'] + prices('luu_tru')['gb128']['gia_thang']);
        $w->get('gioithieu.php?' . $chon); has('Đăng ký cấu hình tùy chỉnh', $w->body); has($gia, $w->body); has('name="vm" value="Standard_B4as_v2"', $w->body);
        $d = ['goi' => 'tuy_chinh', 'vm' => 'Standard_B4as_v2', 'db' => 'Standard_B1ms', 'luu_tru' => 'gb128', 'khu_vuc' => 'eastasia', 'ten' => 'Trung tâm Riêng', 'dien_thoai' => '0900000000', 'email' => ''];
        $w->post('gioithieu.php?' . $chon, ['vm' => 'Standard_B2as_v2'] + $d); eq(0, (int)q_val('SELECT COUNT(*) FROM dang_ky'), 'mức ngừng bán');
        $w->get('gioithieu.php?' . $chon); $w->post('gioithieu.php?' . $chon, $d); has('Đã nhận đăng ký', $w->body);
        $id = (int)q_val('SELECT id FROM dang_ky');
        $sa->get('dangky.php'); has('Tùy chỉnh', $sa->body); has('128 GB', $sa->body);
        $sa->get('khach.php?dk=' . $id); has('value="tuy_chinh" selected', $sa->body); ok(preg_match('/name="ma"[^>]*value="(KH\d{6})"/', $sa->body, $m), 'mã');
        $sa->post('khach.php?dk=' . $id, ['action' => 'tao', 'ma' => $m[1], 'ten' => 'Trung tâm Riêng', 'khu_vuc' => 'eastasia', 'email' => '', 'goi' => 'tuy_chinh', 'vm' => $d['vm'], 'db' => $d['db'], 'luu_tru' => $d['luu_tru']]);
        $k = q_one('SELECT * FROM khach WHERE ma = ?', [strtolower($m[1])]); ok($k, 'đã tạo khách');
        $db = $pre . $k['ma']; register_shutdown_function(fn() => root_pdo()->exec("DROP DATABASE IF EXISTS `$db`; DROP USER IF EXISTS 'sk_$db'@'%', 'sk_$db'@'localhost'"));
        eq([$d['vm'], $d['db'], $d['luu_tru']], [$k['vm_ma'], $k['db_ma'], $k['luu_tru_ma']]);
    },
    'mọi trang quản trị mở được; sửa giá; tạm khóa; POST thiếu CSRF bị chặn' => function () use ($sa, $worker, $ctl) {
        foreach (['index.php', 'khach.php', 'khach.php?ma=kh000001', 'hoadon.php', 'hoadon.php?tt=da_tt', 'gia.php', 'phienban.php', 'dangky.php', 'gioithieu.php'] as $p) { $sa->get($p); eq(200, $sa->code, $p); foreach (['Warning:', 'Fatal', 'Deprecated:', 'SQLSTATE'] as $x) lacks($x, $sa->body); }
        $id = q_val("SELECT id FROM muc_gia WHERE ma = 'gb128'"); $sa->get('gia.php'); $sa->post('gia.php', ["gia[$id]" => '700000', "ban[$id]" => '1']); eq(700000, prices('luu_tru')['gb128']['gia_thang']);
        $sa->go('POST', 'hoadon.php', 'action=da_nhan&id=1'); eq(400, $sa->code);
        $sa->get('khach.php?ma=kh000002'); $sa->post('khach.php?ma=kh000002', ['action' => 'tam_khoa', 'id' => q_val("SELECT id FROM khach WHERE ma='kh000002'")]); $worker(); eq('tam_khoa', q_val("SELECT trang_thai FROM khach WHERE ma='kh000002'"));
        foreach (['config.php', 'lib/hoadon.php', 'bin/worker.php', 'migrations/001_goc.sql'] as $p) eq(403, $sa->get($p)->code, $p);
    },
    'nút Ngừng thuê và Khôi phục trên trang khách' => function () use ($sa, $worker) {
        $id = q_val("SELECT id FROM khach WHERE ma = 'kh000002'"); $g = fn() => q_one('SELECT * FROM khach WHERE id = ?', [$id]);
        $sa->get('khach.php?ma=kh000002'); has('Ngừng thuê', $sa->body);
        $sa->post('khach.php?ma=kh000002', ['action' => 'ngung', 'id' => $id]); has('Đã ghi nhận ngừng thuê', $sa->body); has('bị xóa hẳn sau ngày', $sa->body); has('Khôi phục', $sa->body); $worker(); eq('tam_khoa', $g()['trang_thai']);
        $sa->get('khach.php?ma=kh000002'); $sa->post('khach.php?ma=kh000002', ['action' => 'khoi_phuc', 'id' => $id]); has('Đã khôi phục', $sa->body); $worker(); eq('hoat_dong', $g()['trang_thai']); eq(null, $g()['ngung_luc']);
    },
    'mức sử dụng phía khách vẫn ghi thời gian đo, bỏ câu chú thích' => function () {
        require_once __DIR__ . '/../includes/helpers.php'; require_once __DIR__ . '/../includes/mucdung.php';
        has('Đo lúc 21:24 24/12/2026', usage_panel(['luc' => '2026-12-24 21:24:00'], false)); lacks('5 phút', usage_panel([], false));
    },
    'trang khách: không còn chú thích; khách tự ngừng thuê phải đánh dấu xác nhận, chỉ ảnh hưởng chính mình' => function () use ($tenv, $worker, $api, $tok) {
        eq(405, $api('GET', 'ngung', $tok('kh000001'))[0]); eq(401, $api('POST', 'ngung', null, ['xac_nhan' => true])[0]); eq(422, $api('POST', 'ngung', $tok('kh000001'), [])[0]);
        $g = fn(string $m) => q_one('SELECT * FROM khach WHERE ma = ?', [$m]);
        $w = new Web(serve($tenv('kh000001'))); $w->login('admin', 'Moi12345'); $w->get('admin/goidichvu.php');
        foreach (['khởi động lại, gián đoạn', 'Chỉ tăng được', 'Không mất phí', 'Quét mã bằng', '5 phút một lần'] as $c) lacks($c, $w->body);
        has('Ngừng thuê', $w->body); has('không lấy lại được', $w->body);
        $w->post('admin/goidichvu.php', ['action' => 'ngung']); has('đánh dấu', $w->body); eq(null, $g('kh000001')['ngung_luc']);
        $w->post('admin/goidichvu.php', ['action' => 'ngung', 'xac_nhan' => '1', 'khach' => 'kh000002']); has('Dịch vụ đã ngừng thuê', $w->body); lacks('name="xac_nhan"', $w->body);
        ok($g('kh000001')['ngung_luc']); eq(null, $g('kh000002')['ngung_luc']);
        eq(1, (int)q_val("SELECT COUNT(*) FROM nhat_ky WHERE hanh_dong = 'Khách tự ngừng thuê' AND doi_tuong = 'kh000001'"));
        $w->get('admin/index.php'); has('Dịch vụ đã ngừng thuê', $w->body);
        $worker(); eq('tam_khoa', $g('kh000001')['trang_thai']);
    },
    'trang Tổng quan của khách cảnh báo khi quá hạn' => function () use ($tenv, &$pw) {
        q("UPDATE khach SET ky_den = CURDATE() - INTERVAL 2 DAY WHERE ma = 'kh000002'");
        $w = new Web(serve($tenv('kh000002'))); $w->login('admin', $pw['kh000002']);
        $w->post('matkhau.php', ['mat_khau_cu' => $pw['kh000002'], 'mat_khau' => 'Moi12345', 'mat_khau2' => 'Moi12345']);
        $w->get('admin/index.php'); has('đã hết kỳ ngày', $w->body); has('website sẽ tạm khóa', $w->body);
        q("UPDATE khach SET ky_den = CURDATE() + INTERVAL 20 DAY WHERE ma = 'kh000002'"); $w->get('admin/index.php'); lacks('đã hết kỳ ngày', $w->body);
    },
];
