<?php
require __DIR__ . '/control_lib.php';
control_boot('ph');
$loop = function (FakeCloud $c, int $n = 12) { for ($i = 0; $i < $n; $i++) { rollout_step(); jobs_tick($c); } };
return [
    'cập nhật lần lượt, bỏ qua khách tạm khóa' => function () use ($loop) {
        $a = make_tenant('aa'); $b = make_tenant('bb'); $x = make_tenant('cc'); q("UPDATE khach SET trang_thai = 'tam_khoa' WHERE id = ?", [$x['id']]);
        rollout_start('1.0'); $c = new FakeCloud; rollout_step(); rollout_step(); jobs_tick($c); eq([['deploy', 'aa', '1.0']], $c->calls, 'từng khách một');
        $loop($c); eq([['deploy', 'aa', '1.0'], ['deploy', 'bb', '1.0']], $c->calls); eq('xong', q_val("SELECT trang_thai FROM phien_ban WHERE ma = '1.0'")); eq('1.0', release_current());
    },
    'khách 1 lỗi: dừng, khách 2 giữ bản cũ; sửa xong phát hành tiếp được' => function () use ($loop) {
        $c = new FakeCloud; $c->fail['poll:op:deploy:aa'] = new RuntimeException('thoát mã 1'); rollout_start('1.1'); $loop($c);
        eq([['deploy', 'aa', '1.1']], $c->calls); $r = q_one("SELECT * FROM phien_ban WHERE ma = '1.1'"); eq('loi', $r['trang_thai']); has('aa', $r['ghi_chu']);
        eq(['1.0', '1.0'], array_column(q_all("SELECT phien_ban FROM khach WHERE ma IN ('aa','bb')"), 'phien_ban')); eq('1.0', release_current(), 'khách mới không cài bản lỗi');
        sleep(1); $c->fail = []; rollout_start('1.1'); $loop($c); eq('xong', q_val("SELECT trang_thai FROM phien_ban WHERE ma = '1.1'")); eq('1.1', q_val("SELECT phien_ban FROM khach WHERE ma = 'bb'"));
    },
    'mã phiên bản lạ bị từ chối' => function () { foreach (['', '../x', "1;rm", str_repeat('1', 41)] as $v) throws(DomainException::class, fn() => rollout_start($v)); },
];
