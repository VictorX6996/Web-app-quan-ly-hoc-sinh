<?php
// Gói dịch vụ (chỉ có ở chế độ SaaS): mức sử dụng, mức đang thuê, đặt nâng cấp, hóa đơn và mã QR.
// Dữ liệu lấy từ web quản trị, không lưu ở CSDL của khách.
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/dichvu.php';
require APP_ROOT . '/includes/mucdung.php';
$u = require_role('admin');
if (!SAAS_MODE) redirect('admin/index.php');

if (is_post()) {
    csrf_check();
    $act = post_str('action');
    if ($act === 'nang_cap') $r = control_call('POST', 'nangcap', ['loai' => post_str('loai', 10), 'ma' => post_str('ma', 40)]);
    elseif ($act === 'huy') $r = control_call('POST', 'nangcap', ['huy' => post_str('so', 20)]);
    else redirect('admin/goidichvu.php');
    if ($r === null) flash('err', 'Chưa kết nối được trang quản lý dịch vụ. Vui lòng thử lại sau.');
    elseif (isset($r['loi'])) flash('err', $r['loi']);
    elseif ($act === 'nang_cap') { write_log('Đặt nâng cấp dịch vụ', $r['hoa_don']['so'], $r['hoa_don']['mo_ta']); flash('ok', "Đã lập hóa đơn {$r['hoa_don']['so']}. Hệ thống nâng cấp sau khi nhận được thanh toán."); }
    else { write_log('Hủy hóa đơn dịch vụ', post_str('so', 20)); flash('ok', 'Đã hủy hóa đơn.'); }
    redirect('admin/goidichvu.php');
}

$d = control_call('GET', 'trangthai');
$tien = fn($n) => number_format((int)$n, 0, ',', '.') . 'đ';
render_header('Gói dịch vụ', 'admin/goidichvu.php');
echo page_head('Gói dịch vụ');
if (!$d || isset($d['loi'])) {
    echo '<div class="alert err" role="alert">Chưa kết nối được trang quản lý dịch vụ. Các chức năng dạy và học vẫn dùng bình thường; vui lòng thử lại sau.</div>';
    render_footer();
    exit;
}
$k = $d['khach'];
if ($k['ky_den'] < date('Y-m-d')) echo '<div class="alert err" role="alert">Dịch vụ đã hết kỳ ngày ' . e(fmt_date($k['ky_den'])) . '. Vui lòng thanh toán hóa đơn tháng bên dưới.</div>';

// Hóa đơn chờ trả hiện trước tiên, kèm mã QR
foreach ($d['hoa_don'] as $h) if ($h['trang_thai'] === 'cho_tt') {
    echo panel("Chờ thanh toán · {$h['so']}", '<p>' . e($h['mo_ta']) . '</p>' . ($h['qr']
        ? '<div class="qr"><img alt="Mã QR chuyển khoản ' . e($h['so']) . '" src="data:image/svg+xml;base64,' . base64_encode($h['qr']) . '"><dl class="info"><dt>Số tài khoản</dt><dd>' . e($d['ngan_hang']['stk']) . '</dd><dt>Chủ tài khoản</dt><dd>' . e($d['ngan_hang']['ten'])
            . '</dd><dt>Số tiền</dt><dd>' . e($tien($h['so_tien'])) . '</dd><dt>Nội dung</dt><dd>' . e($h['so']) . '</dd></dl></div><p class="note">Quét mã bằng ứng dụng ngân hàng, giữ nguyên nội dung chuyển khoản.</p>'
        : '<p>Số tiền: <b>' . e($tien($h['so_tien'])) . '</b>. Vui lòng liên hệ nhà cung cấp để nhận thông tin chuyển khoản.</p>')
        . ($h['loai'] === 'nang_cap' ? action_button('huy', ['so' => $h['so']], 'Hủy yêu cầu', 'btn sm ghost', "Hủy hóa đơn {$h['so']}?") : ''));
}

echo '<div class="cols">' . panel('Mức sử dụng', usage_panel($d['su_dung']))
    . panel('Đang thuê', '<dl class="info">' . implode('', array_map(fn($m) => '<dt>' . e($m['ten']) . '</dt><dd>' . e($m['hien_tai']['mo_ta'] ?? '—') . '</dd>', $d['muc'])) . '<dt>Giá mỗi tháng</dt><dd><b>' . e($tien($d['gia_thang'])) . '</b></dd><dt>Kỳ hiện tại</dt><dd>'
        . e(fmt_date($k['ky_tu']) . ' – ' . fmt_date($k['ky_den'])) . '</dd><dt>Phiên bản</dt><dd>' . e(APP_VERSION) . '</dd></dl>') . '</div>';

$note = ['vm' => 'Trang web khởi động lại, gián đoạn vài phút.', 'db' => 'Database khởi động lại, gián đoạn vài phút.', 'luu_tru' => 'Chỉ tăng được, không giảm lại được.'];
foreach ($d['muc'] as $loai => $m) echo panel('Nâng cấp ' . mb_strtolower($m['ten']), table(['Mức', 'Cấu hình', 'Giá mỗi tháng', 'Trả ngay cho kỳ này', ''], array_map(fn($x) => [e($x['ten']), e($x['mo_ta']), e($tien($x['gia_thang'])), '<b>' . e($tien($x['tra_ngay'])) . '</b>',
    action_button('nang_cap', ['loai' => $loai, 'ma' => $x['ma']], 'Nâng cấp', 'btn sm', "Lập hóa đơn {$tien($x['tra_ngay'])} để nâng lên {$x['mo_ta']}?")], $m['cao_hon']), 'Bạn đang dùng mức cao nhất.') . '<p class="note">' . e($note[$loai] ?? '') . '</p>');

$tt = function ($h) {
    if ($h['trang_thai'] === 'cho_tt') return tag('Chờ thanh toán', 'y');
    if ($h['trang_thai'] === 'da_huy') return tag('Đã hủy');
    if ($h['loai'] === 'hang_thang') return tag('Đã thanh toán', 'g');
    return match ($h['tien_trinh']) { 'xong' => tag('Đã nâng cấp', 'g'), 'loi' => tag('Đã thanh toán · nhà cung cấp đang xử lý', 'y'), default => tag('Đã thanh toán · đang nâng cấp', 'y') };
};
echo panel('Hóa đơn', table(['Số', 'Ngày', 'Nội dung', 'Số tiền', 'Trạng thái'], array_map(fn($h) => [e($h['so']), e(fmt_date($h['tao_luc'])), e($h['mo_ta']), e($tien($h['so_tien'])), $tt($h)], $d['hoa_don']), 'Chưa có hóa đơn.'));
render_footer();
