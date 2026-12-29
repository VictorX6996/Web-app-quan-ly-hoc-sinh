<?php
require __DIR__ . '/control_lib.php';
control_boot('hd');
$jobs = fn(int $k) => (int)q_val('SELECT COUNT(*) FROM tac_vu WHERE khach_id = ?', [$k]);
return [
    'tính tiền theo ngày còn lại, làm tròn lên 1.000đ' => function () {
        eq(100000, prorate(300000, 600000, 10)); eq(24000, prorate(100000, 200000, 7)); eq(300000, prorate(300000, 600000, 30));
    },
    'mã khách: chỉ chữ thường và số, không trùng' => function () {
        [$k] = tenant_create(['ten' => 'X', 'khu_vuc' => 'eastasia']); ok(preg_match('/^kh\d{6}$/', $k['ma']), 'mã tự sinh'); eq('Tùy chỉnh', package_name(['vm_ma' => 'x'] + $k)); eq('Cơ bản', package_name($k));
        foreach (['A b', '../x', 'a', str_repeat('a', 21), '1abc'] as $bad) throws(DomainException::class, fn() => tenant_create(['ma' => $bad, 'ten' => 'X', 'khu_vuc' => 'eastasia']));
        throws(DomainException::class, fn() => tenant_create(['ma' => 'abc', 'ten' => 'X', 'khu_vuc' => 'sao-hoa']));
        [$k, $tok] = tenant_create(['ma' => 'kt', 'ten' => 'X', 'khu_vuc' => 'eastasia']);
        eq(64, strlen($tok)); eq(hash('sha256', $tok), $k['token_bam']);
        throws(DomainException::class, fn() => tenant_create(['ma' => 'kt', 'ten' => 'X', 'khu_vuc' => 'eastasia']));
    },
    'nâng cấp: đúng giá, chặn mức thấp hơn và đơn trùng' => function () {
        $k = make_tenant('nc', 10); $p = prices('vm'); $cur = $p['Standard_B2ats_v2']; $new = $p['Standard_B2als_v2'];
        $h = invoice_upgrade($k['id'], 'vm', 'Standard_B2als_v2');
        eq(prorate($cur['gia_thang'], $new['gia_thang'], 10), (int)$h['so_tien']); eq('cho_tt', $h['trang_thai']); ok(preg_match('/^SK\d{6}$/', $h['so']));
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'vm', 'Standard_B4as_v2'), 'đang chờ');
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'db', 'Standard_B1ms'), 'cao hơn');
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'db', 'khong-co'));
        invoice_upgrade($k['id'], 'luu_tru', 'gb64');
        eq('Standard_B2ats_v2', tenant_get($k['id'])['vm_ma'], 'chưa trả tiền thì chưa đổi');
        eq(0, count((new FakeCloud)->calls));
    },
    'trả tiền hai lần chỉ nâng cấp một lần' => function () use ($jobs) {
        $k = make_tenant('hai'); $k2 = make_tenant('khac'); $h = invoice_upgrade($k['id'], 'db', 'Standard_B2s');
        eq(true, invoice_paid($h['id'], admin_id())); eq(false, invoice_paid($h['id'], admin_id())); eq(1, $jobs($k['id']));
        $c = new FakeCloud; jobs_tick($c); eq([['resizeDb', 'hai', 'Standard_B2s']], $c->calls);
        eq('Standard_B1ms', tenant_get($k['id'])['db_ma'], 'Azure chưa xong thì chưa đổi');
        jobs_tick($c); eq('Standard_B2s', tenant_get($k['id'])['db_ma']); eq(1, count($c->calls)); eq($k2, tenant_get($k2['id']), 'khách khác không đổi');
        eq(false, invoice_cancel($h['id'], admin_id()), 'đã trả thì không hủy được');
    },
    'Azure lỗi: hóa đơn vẫn đã trả, chạy lại được, lỗi tạm thời tự thử lại' => function () {
        $k = make_tenant('loi'); $h = invoice_upgrade($k['id'], 'luu_tru', 'gb32'); invoice_paid($h['id'], admin_id());
        $c = new FakeCloud; $c->fail['growStorage'] = new CloudRetry('bận'); jobs_tick($c);
        $j = q_one('SELECT * FROM tac_vu WHERE khach_id = ?', [$k['id']]); eq('cho', $j['trang_thai']); eq(1, (int)$j['lan_thu']); ok($j['thu_lai_luc']);
        jobs_tick($c); eq(1, count($c->calls), 'chưa tới giờ thì chưa thử lại');
        q('UPDATE tac_vu SET thu_lai_luc = NULL WHERE id = ?', [$j['id']]);
        $c->fail['growStorage'] = new RuntimeException('hỏng'); jobs_tick($c);
        $j = q_one('SELECT * FROM tac_vu WHERE id = ?', [$j['id']]); eq('loi', $j['trang_thai']); has('hỏng', $j['loi']);
        eq('da_tt', q_val('SELECT trang_thai FROM hoa_don WHERE id = ?', [$h['id']]));
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'luu_tru', 'gb64'), 'đang chờ');
        $c->fail = []; ok(job_retry($j['id'])); jobs_tick($c); jobs_tick($c); eq('gb32', tenant_get($k['id'])['luu_tru_ma']);
        eq(false, job_retry($j['id']), 'đã xong thì không chạy lại');
    },
    'mỗi khách một tác vụ một lúc, khách khác vẫn chạy' => function () {
        $a = make_tenant('ka'); $b = make_tenant('kb');
        foreach ([['vm', 'Standard_B2als_v2'], ['db', 'Standard_B2s']] as [$l, $m]) invoice_paid(invoice_upgrade($a['id'], $l, $m)['id'], admin_id());
        invoice_paid(invoice_upgrade($b['id'], 'vm', 'Standard_B2als_v2')['id'], admin_id());
        $c = new FakeCloud; $c->busy = ['op:resizeVm:ka']; jobs_tick($c); jobs_tick($c);
        eq([['resizeVm', 'ka', 'Standard_B2als_v2'], ['resizeVm', 'kb', 'Standard_B2als_v2']], $c->calls);
        eq('Standard_B2als_v2', tenant_get($b['id'])['vm_ma']);
        $c->busy = []; jobs_tick($c); jobs_tick($c); jobs_tick($c); eq('Standard_B2s', tenant_get($a['id'])['db_ma']);
    },
    'hóa đơn tháng: tạo trước 7 ngày, không trùng, trả xong gia hạn 30 ngày' => function () {
        q("UPDATE khach SET trang_thai = 'tam_khoa'"); $k = make_tenant('th', 7); make_tenant('th2', 8);
        eq(1, invoice_monthly()); eq(0, invoice_monthly());
        $h = q_one("SELECT * FROM hoa_don WHERE khach_id = ? AND loai = 'hang_thang'", [$k['id']]); eq(tenant_price($k), (int)$h['so_tien']);
        invoice_paid($h['id'], admin_id()); eq(date('Y-m-d', strtotime('+37 days')), tenant_get($k['id'])['ky_den']); eq(0, invoice_monthly());
    },
    'nâng cấp khi đã có hóa đơn tháng sau: tiền tháng sau tính lại' => function () {
        $k = make_tenant('tl', 5); invoice_monthly(); $h = invoice_upgrade($k['id'], 'vm', 'Standard_B4as_v2'); invoice_paid($h['id'], admin_id());
        $c = new FakeCloud; jobs_tick($c); jobs_tick($c);
        eq(tenant_price(tenant_get($k['id'])), (int)q_val("SELECT so_tien FROM hoa_don WHERE khach_id = ? AND loai = 'hang_thang'", [$k['id']]));
    },
    'quá hạn thì phải trả hóa đơn tháng trước khi nâng cấp; tạm khóa không đặt được' => function () {
        $k = make_tenant('qh', -1); throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'vm', 'Standard_B2als_v2'), 'hóa đơn tháng');
        q("UPDATE khach SET trang_thai = 'tam_khoa' WHERE id = ?", [$k['id']]); throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'vm', 'Standard_B2als_v2'));
    },
    'worker chạy xen lúc đang tạo khách: không phá tác vụ tạo' => function () {
        [$k] = tenant_create(['ma' => 'xen', 'ten' => 'X', 'khu_vuc' => 'eastasia']);
        $c = new class implements Cloud {
            public function url(array $k): string { return 'x'; }
            public function create(array $k, array $s): ?string { jobs_tick(new FakeCloud); jobs_tick(new FakeCloud); return 'op:tao'; }
            public function resizeVm(array $k, string $ma): ?string { return null; } public function resizeDb(array $k, string $ma): ?string { return null; }
            public function growStorage(array $k, int $gb): ?string { return null; } public function suspend(array $k): ?string { return null; } public function resume(array $k): ?string { return null; } public function destroy(array $k): ?string { return null; }
            public function deploy(array $k, string $v): ?string { return null; } public function poll(string $op): bool { return true; } public function metrics(array $k): array { return []; }
            public function capacity(array $k, string $loai, string $ma): ?string { return null; }
        };
        $id = tenant_provision($c, $k, []); $j = q_one('SELECT * FROM tac_vu WHERE id = ?', [$id]); eq('dang_tao', tenant_get($k['id'])['trang_thai']); eq('dang_chay', $j['trang_thai']); eq('op:tao', $j['thao_tac']); eq(null, $j['loi']);
        q("UPDATE tac_vu SET thao_tac = 'dang_tao', bat_dau = NOW() - INTERVAL 10 MINUTE WHERE id = ?", [$id]); jobs_tick(new FakeCloud); eq('loi', tenant_get($k['id'])['trang_thai'], 'web chết giữa chừng thì báo lỗi để tạo lại');
    },
    'không gia hạn giá cũ khi còn nâng cấp dang dở' => function () {
        $k = make_tenant('giacu', 3); $u = invoice_upgrade($k['id'], 'vm', 'Standard_B4as_v2'); invoice_monthly();
        $m = (int)q_val("SELECT id FROM hoa_don WHERE khach_id = ? AND loai = 'hang_thang'", [$k['id']]);
        throws(DomainException::class, fn() => invoice_paid($m, admin_id()), $u['so']); eq('cho_tt', invoice_get($m)['trang_thai']);
        invoice_paid($u['id'], admin_id()); throws(DomainException::class, fn() => invoice_paid($m, admin_id()), $u['so']);
        $c = new FakeCloud; jobs_tick($c); jobs_tick($c); eq(true, invoice_paid($m, admin_id())); eq(tenant_price(tenant_get($k['id'])), invoice_get($m)['so_tien']);
        $p = prices('db'); eq(prorate($p['Standard_B1ms']['gia_thang'], $p['Standard_B2s']['gia_thang'], 33), upgrade_quote(tenant_get($k['id']), 'db', 'Standard_B2s')[0], 'gia hạn sớm thì tính đủ số ngày');
    },
    'khách đang tạm khóa: không nhận tiền nâng cấp' => function () {
        $k = make_tenant('khoa'); $u = invoice_upgrade($k['id'], 'vm', 'Standard_B2als_v2'); q("UPDATE khach SET trang_thai = 'tam_khoa' WHERE id = ?", [$k['id']]);
        throws(DomainException::class, fn() => invoice_paid($u['id'], admin_id()), 'Mở lại'); eq('cho_tt', invoice_get($u['id'])['trang_thai']);
    },
    'hạ cấp: đổi mức khi Azure xong, tính lại tháng sau, không lập hóa đơn' => function () use ($jobs) {
        $k = make_tenant('ha', 5); q("UPDATE khach SET vm_ma = 'Standard_B2as_v2', db_ma = 'Standard_B2s' WHERE id = ?", [$k['id']]); invoice_monthly();
        $m = (int)q_val("SELECT id FROM hoa_don WHERE khach_id = ?", [$k['id']]); $c = new FakeCloud;
        downgrade_request($k['id'], 'vm', 'Standard_B2ats_v2', $c);
        throws(DomainException::class, fn() => downgrade_request($k['id'], 'db', 'Standard_B1ms', $c), 'tác vụ');
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'vm', 'Standard_B4as_v2'), 'hạ cấp');
        throws(DomainException::class, fn() => invoice_paid($m, admin_id()), 'hạ cấp');
        jobs_tick($c); eq([['resizeVm', 'ha', 'Standard_B2ats_v2']], $c->calls); eq('Standard_B2as_v2', tenant_get($k['id'])['vm_ma'], 'Azure chưa xong thì chưa đổi');
        jobs_tick($c); eq('Standard_B2ats_v2', tenant_get($k['id'])['vm_ma']); eq(tenant_price(tenant_get($k['id'])), (int)invoice_get($m)['so_tien']);
        downgrade_request($k['id'], 'db', 'Standard_B1ms', $c); jobs_tick($c); jobs_tick($c); eq('Standard_B1ms', tenant_get($k['id'])['db_ma']);
        eq(1, (int)q_val('SELECT COUNT(*) FROM hoa_don WHERE khach_id = ?', [$k['id']])); eq(2, $jobs($k['id'])); eq(true, invoice_paid($m, admin_id()));
    },
    'hạ cấp: chặn dung lượng, mức không thấp hơn, khách tạm khóa, nâng cấp dang dở, khu vực hết máy' => function () use ($jobs) {
        $k = make_tenant('hb'); q("UPDATE khach SET vm_ma = 'Standard_B2als_v2', luu_tru_ma = 'gb64' WHERE id = ?", [$k['id']]); $c = new FakeCloud;
        $no = fn(string $l, string $m, string $msg = '') => throws(DomainException::class, fn() => downgrade_request($k['id'], $l, $m, $c), $msg);
        $no('luu_tru', 'gb32', 'Dung lượng'); $no('vm', 'Standard_B2als_v2', 'thấp hơn'); $no('vm', 'Standard_B4as_v2', 'thấp hơn'); $no('vm', 'khong-co'); $no('xx', 'x');
        $h = invoice_upgrade($k['id'], 'vm', 'Standard_B4as_v2'); $no('vm', 'Standard_B2ats_v2', $h['so']); invoice_cancel($h['id'], admin_id());
        $c->full = 'hết máy'; $no('vm', 'Standard_B2ats_v2', 'hết máy'); $c->full = null;
        q("UPDATE khach SET trang_thai = 'tam_khoa' WHERE id = ?", [$k['id']]); $no('vm', 'Standard_B2ats_v2', 'hoạt động'); eq(0, $jobs($k['id']));
    },
    'hạ cấp lỗi: giữ mức cũ, không chạy lại tác vụ cũ mà đặt lại từ đầu' => function () {
        $k = make_tenant('hc'); q("UPDATE khach SET vm_ma = 'Standard_B2als_v2' WHERE id = ?", [$k['id']]); $c = new FakeCloud; $c->fail['resizeVm'] = new RuntimeException('hỏng');
        $id = downgrade_request($k['id'], 'vm', 'Standard_B2ats_v2', $c); jobs_tick($c); eq('loi', q_val('SELECT trang_thai FROM tac_vu WHERE id = ?', [$id])); eq('Standard_B2als_v2', tenant_get($k['id'])['vm_ma']);
        eq(false, job_retry($id)); $c->fail = []; downgrade_request($k['id'], 'vm', 'Standard_B2ats_v2', $c); jobs_tick($c); jobs_tick($c); eq('Standard_B2ats_v2', tenant_get($k['id'])['vm_ma']);
    },
    'khách tự hạ: chặn khi quá hạn hoặc RAM không vừa, người vận hành vẫn hạ được' => function () use ($jobs) {
        $k = make_tenant('hd'); q("UPDATE khach SET vm_ma = 'Standard_B2als_v2' WHERE id = ?", [$k['id']]); $c = new FakeCloud; $g = fn() => tenant_get($k['id']);
        q('INSERT INTO so_lieu (khach_id, luc, vm_ram) VALUES (?, NOW(), 40)', [$k['id']]);
        throws(DomainException::class, fn() => downgrade_by_tenant($g(), 'vm', 'Standard_B2ats_v2', $c), 'RAM');
        q('UPDATE so_lieu SET vm_ram = 15 WHERE khach_id = ?', [$k['id']]); q('UPDATE khach SET ky_den = CURDATE() - INTERVAL 1 DAY WHERE id = ?', [$k['id']]);
        throws(DomainException::class, fn() => downgrade_by_tenant($g(), 'vm', 'Standard_B2ats_v2', $c), 'quá hạn'); q('UPDATE khach SET ky_den = CURDATE() + INTERVAL 9 DAY WHERE id = ?', [$k['id']]);
        throws(DomainException::class, fn() => downgrade_by_tenant($g(), 'luu_tru', 'gb20', $c), 'Dung lượng'); eq(0, $jobs($k['id'])); eq(null, downgrade_status($k['id']));
        downgrade_by_tenant($g(), 'vm', 'Standard_B2ats_v2', $c); eq('cho', downgrade_status($k['id'])['trang_thai']); throws(DomainException::class, fn() => downgrade_by_tenant($g(), 'vm', 'Standard_B2ats_v2', $c), 'tác vụ');
        $c->fail['resizeVm'] = new RuntimeException('bí mật Azure'); jobs_tick($c); eq('loi', downgrade_status($k['id'])['trang_thai']); lacks('bí mật', json_encode(downgrade_status($k['id']), JSON_UNESCAPED_UNICODE));
        q('UPDATE so_lieu SET vm_ram = 40 WHERE khach_id = ?', [$k['id']]); $c->fail = []; downgrade_request($k['id'], 'vm', 'Standard_B2ats_v2', $c); jobs_tick($c); jobs_tick($c);
        eq('Standard_B2ats_v2', $g()['vm_ma']); eq(null, downgrade_status($k['id']));
    },
    'cảnh báo khi RAM đang dùng không vừa mức mới' => function () {
        $p = prices('vm'); $a = $p['Standard_B2als_v2']; $b = $p['Standard_B2ats_v2'];
        has('1,6 GB', downgrade_warning($a, $b, 40.0)); eq('', downgrade_warning($a, $b, 15.0)); has('Chưa có số liệu', downgrade_warning($a, $b, null));
    },
    'tạm khóa và mở lại' => function () {
        $k = make_tenant('tk'); job_push($k['id'], 'tam_khoa'); $c = new FakeCloud; jobs_tick($c); jobs_tick($c); eq('tam_khoa', tenant_get($k['id'])['trang_thai']);
        job_push($k['id'], 'mo_lai'); jobs_tick($c); jobs_tick($c); eq('hoat_dong', tenant_get($k['id'])['trang_thai']);
    },
    'tên mức trùng tên gói; mức ngoài gói không còn bán' => function () {
        foreach (packages() as $g) foreach (['vm', 'db'] as $l) eq($g['ten'], prices($l)[$g[$l]]['ten']);
        foreach (['Standard_B1s', 'Standard_B2as_v2'] as $m) eq(0, (int)prices('vm')[$m]['dang_ban']);
    },
];
