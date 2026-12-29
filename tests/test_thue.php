<?php
// Quá hạn thanh toán (tự tạm khóa sau 7 ngày) và ngừng thuê (xóa hẳn sau 30 ngày).
require __DIR__ . '/control_lib.php';
control_boot('thue');
require_once APP_ROOT . '/control/lib/cloud_azure.php';
$tick = function (FakeCloud $c) { rent_sweep(); jobs_tick($c); jobs_tick($c); };
$late = fn(int $id, int $days) => q('UPDATE khach SET ky_den = CURDATE() - INTERVAL ? DAY WHERE id = ?', [$days, $id]);
$ago = fn(int $id, int $days) => q('UPDATE khach SET ngung_luc = NOW() - INTERVAL ? DAY WHERE id = ?', [$days, $id]);
$bill = fn(int $id) => q_one("SELECT * FROM hoa_don WHERE khach_id = ? AND loai = 'hang_thang' ORDER BY id DESC", [$id]);
return [
    'quá hạn đúng 7 ngày vẫn dùng được, sang ngày thứ 8 thì tự tạm khóa' => function () use ($tick, $late) {
        $k = make_tenant('qa'); $c = new FakeCloud;
        $late($k['id'], 7); $tick($c); eq('hoat_dong', tenant_get($k['id'])['trang_thai']); eq([], $c->calls);
        $late($k['id'], 8); $tick($c); $k = tenant_get($k['id']); eq('tam_khoa', $k['trang_thai']); eq('qua_han', $k['ly_do_khoa']); eq([['suspend', 'qa', null]], $c->calls);
        $tick($c); eq(1, count($c->calls), 'không khóa lại lần nữa');
    },
    'trả hóa đơn tháng thì khách bị khóa do quá hạn được mở lại' => function () use ($tick, $late, $bill) {
        $k = make_tenant('qb', 3); invoice_monthly(); $late($k['id'], 40); $c = new FakeCloud; $tick($c); eq('tam_khoa', tenant_get($k['id'])['trang_thai']);
        eq(true, invoice_paid((int)$bill($k['id'])['id'], admin_id())); $tick($c);
        $k = tenant_get($k['id']); eq('hoat_dong', $k['trang_thai']); eq(null, $k['ly_do_khoa']); eq(['suspend', 'resume'], array_column($c->calls, 0));
    },
    'người vận hành tự mở lại khách quá hạn: được thêm 7 ngày' => function () use ($tick, $late) {
        $k = make_tenant('qc'); $late($k['id'], 20); $c = new FakeCloud; $tick($c);
        reopen_tenant($k['id']); $tick($c); eq('hoat_dong', tenant_get($k['id'])['trang_thai']);
        q('UPDATE khach SET mo_lai_luc = NOW() - INTERVAL 8 DAY WHERE id = ?', [$k['id']]); $tick($c); eq('tam_khoa', tenant_get($k['id'])['trang_thai']);
    },
    'tạm khóa lỗi thì không tự đẩy lại liên tục' => function () use ($tick, $late) {
        $k = make_tenant('qd'); $late($k['id'], 9); $c = new FakeCloud; $c->fail['suspend'] = new RuntimeException('hỏng'); $tick($c); $tick($c);
        eq(1, (int)q_val('SELECT COUNT(*) FROM tac_vu WHERE khach_id = ?', [$k['id']]));
    },
    'ngừng thuê: hủy hóa đơn chờ, tắt máy, chưa đủ 30 ngày thì chưa xóa' => function () use ($tick, $ago, $bill) {
        $k = make_tenant('na', 3); invoice_monthly(); $u = invoice_upgrade($k['id'], 'vm', 'Standard_B2als_v2'); $c = new FakeCloud;
        cancel_rent($k['id']); eq(0, (int)q_val("SELECT COUNT(*) FROM hoa_don WHERE khach_id = ? AND trang_thai = 'cho_tt'", [$k['id']]));
        throws(DomainException::class, fn() => invoice_upgrade($k['id'], 'db', 'Standard_B2s'), 'ngừng thuê');
        $tick($c); eq('tam_khoa', tenant_get($k['id'])['trang_thai']); eq(0, invoice_monthly());
        $ago($k['id'], 29); $tick($c); eq(['suspend'], array_column($c->calls, 0));
        throws(DomainException::class, fn() => reopen_tenant($k['id']), 'ngừng thuê');
        throws(DomainException::class, fn() => cancel_rent($k['id']));
    },
    'khôi phục trong 30 ngày: mở lại, hóa đơn tháng được lập lại' => function () use ($tick, $ago, $bill) {
        $k = make_tenant('nb', 3); invoice_monthly(); $c = new FakeCloud; cancel_rent($k['id']); $tick($c); $ago($k['id'], 10);
        restore_rent($k['id']); $tick($c); $k = tenant_get($k['id']); eq('hoat_dong', $k['trang_thai']); eq(null, $k['ngung_luc']); eq('cho_tt', $bill($k['id'])['trang_thai']);
    },
    'đủ 30 ngày: xóa máy và database, giữ hóa đơn, token cũ mất hiệu lực, không khôi phục được' => function () use ($tick, $ago, $bill) {
        [$k, $token] = tenant_create(['ma' => 'nc', 'ten' => 'X', 'khu_vuc' => 'eastasia']); q("UPDATE khach SET trang_thai = 'hoat_dong', ky_den = CURDATE() + INTERVAL 3 DAY WHERE id = ?", [$k['id']]);
        invoice_monthly(); $c = new FakeCloud; cancel_rent($k['id']); $tick($c); $ago($k['id'], 31); $tick($c);
        eq('da_xoa', tenant_get($k['id'])['trang_thai']); eq(['suspend', 'destroy'], array_values(array_column(array_filter($c->calls, fn($x) => $x[1] === 'nc'), 0)));
        eq(null, tenant_by_token($token)); ok($bill($k['id']), 'còn hóa đơn'); throws(DomainException::class, fn() => restore_rent($k['id']), 'đã xóa');
        $tick($c); eq(2, count(array_filter($c->calls, fn($x) => $x[1] === 'nc')));
    },
    'đang hoạt động hoặc chỉ quá hạn thì không bao giờ bị xóa' => function () use ($tick, $late) {
        $k = make_tenant('nd'); $late($k['id'], 400); $c = new FakeCloud; $tick($c); $tick($c); ok(!in_array('destroy', array_column(array_filter($c->calls, fn($x) => $x[1] === 'nd'), 0), true));
    },
    'Azure: xóa đúng tài nguyên của một khách, theo thứ tự phụ thuộc' => function () {
        $rg = '/resourceGroups/rg-k/providers/';
        $left = ['virtualMachines/vm-nx', 'flexibleServers/songka-nx-abc', 'networkInterfaces/nic-nx', 'disks/dia-nx', 'privateDnsZones/songka-nx-abc.private.mysql.database.azure.com/virtualNetworkLinks/vnet-nx',
            'publicIPAddresses/ip-nx', 'privateDnsZones/songka-nx-abc.private.mysql.database.azure.com', 'virtualNetworks/vnet-nx', 'networkSecurityGroups/nsg-nx'];
        $left = array_combine($left, $left); $deleted = [];
        $http = function (string $m, string $url) use (&$left, &$deleted, $rg) {
            has($rg, $url); $path = explode('?', $url)[0];
            foreach ($left as $r) if (str_ends_with($path, "/$r")) { if ($m === 'DELETE') { $deleted[] = $r; unset($left[$r]); return [202, [], []]; } return [200, ['properties' => ['provisioningState' => 'Succeeded']], []]; }
            return [404, ['error' => ['code' => 'ResourceNotFound']], []];
        };
        $a = new AzureCloud($http, ['sub' => 's', 'rg' => 'rg-k', 'hau_to' => 'abc'], fn() => null);
        $op = $a->destroy(['ma' => 'nx']); for ($i = 0; $i < 12 && !$a->poll($op); $i++);
        eq([], $left); eq(9, count($deleted)); ok(array_search('virtualMachines/vm-nx', $deleted) < array_search('networkInterfaces/nic-nx', $deleted)); eq('networkSecurityGroups/nsg-nx', end($deleted));
        eq(true, $a->poll($op), 'chạy lại khi đã xóa hết vẫn ổn');
    },
];
