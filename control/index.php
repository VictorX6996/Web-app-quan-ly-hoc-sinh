<?php
// Tổng quan: mọi khách, mức dùng, cảnh báo, tác vụ gần đây.
require __DIR__ . '/lib/boot.php';
require_operator();
if (is_post()) {
    if (post_str('action') === 'chay_lai') flash(job_retry((int)post_int('tac_vu')) ? 'ok' : 'err', 'Tác vụ ' . (q_val("SELECT trang_thai FROM tac_vu WHERE id = ?", [(int)post_int('tac_vu')]) === 'cho' ? 'đã được đưa lại vào hàng đợi.' : 'không chạy lại được.'));
    redirect('index.php');
}
$ks = q_all('SELECT * FROM khach ORDER BY ma'); $rows = []; $canh = []; $thu = 0;
foreach ($ks as $k) {
    $u = tenant_usage($k); $gia = tenant_price($k);
    if ($k['trang_thai'] === 'hoat_dong') {
        $thu += $gia;
        foreach (USAGE_ITEMS as $c => $t) if (($u[$c] ?? 0) >= 80) $canh[] = ma_hien($k['ma']) . ": $t " . number_format($u[$c], 1, ',', '.') . '%';
        if (!$k['nhip_cuoi'] || strtotime($k['nhip_cuoi']) < time() - 900) $canh[] = ma_hien($k['ma']) . ": máy web không gửi tín hiệu từ " . fmt_date($k['nhip_cuoi'], 'H:i d/m');
        if ($k['ky_den'] < date('Y-m-d')) $canh[] = ma_hien($k['ma']) . ": quá hạn thanh toán từ " . fmt_date($k['ky_den']);
    }
    $pc = fn($x) => $x === null ? '—' : e(number_format($x, 0)) . '%';
    $rows[] = ['<a href="' . e(url('khach.php?ma=' . $k['ma'])) . '"><b>' . e($k['ten']) . '</b></a><br><small class="note">' . e(ma_hien($k['ma']) . ' · ' . $k['khu_vuc']) . '</small>', ct_tag('khach', $k['trang_thai']),
        $pc($u['vm_cpu']) . ' / ' . $pc($u['vm_ram']), $pc($u['db_cpu']) . ' / ' . $pc($u['db_ram']), $pc($u['db_luu_tru']), $pc($u['vm_dia']), e($k['phien_ban'] ?? '—'), e(money($gia)), e(fmt_date($k['ky_den']))];
}
$jobs = q_all('SELECT t.*, k.ma FROM tac_vu t JOIN khach k ON k.id = t.khach_id ORDER BY t.id DESC LIMIT 10');
ct_header('Tổng quan', 'index.php');
echo page_head('Tổng quan') . stats([[count(array_filter($ks, fn($k) => $k['trang_thai'] === 'hoat_dong')), 'Khách đang hoạt động'], [money($thu), 'Doanh thu mỗi tháng'],
    [(int)q_val("SELECT COUNT(*) FROM hoa_don WHERE trang_thai = 'cho_tt'"), 'Hóa đơn chờ thanh toán'], [(int)q_val("SELECT COUNT(*) FROM tac_vu WHERE trang_thai = 'loi'"), 'Tác vụ lỗi']]);
if ($canh) echo '<div class="alert err" role="alert"><b>Cần chú ý</b><ul class="plain">' . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $canh)) . '</ul></div>';
echo panel('Khách hàng và mức sử dụng', table(['Khách', 'Trạng thái', 'Web CPU / RAM', 'Database CPU / RAM', 'Dung lượng DB', 'Ổ đĩa web', 'Phiên bản', 'Giá tháng', 'Hết kỳ'], $rows, 'Chưa có khách. Tạo khách đầu tiên ở mục Khách hàng.'));
echo panel('Tác vụ gần đây', jobs_table($jobs));
ct_footer();
