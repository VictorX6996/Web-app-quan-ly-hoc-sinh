<?php
// Gói dịch vụ (chỉ có ở chế độ SaaS): mức sử dụng, mức đang thuê, đặt nâng cấp, hạ cấp, hóa đơn và mã QR.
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
    elseif ($act === 'ha_cap') $r = control_call('POST', 'hacap', ['loai' => post_str('loai', 10), 'ma' => post_str('ma', 40)]);
    elseif ($act === 'huy') $r = control_call('POST', 'nangcap', ['huy' => post_str('so', 20)]);
    elseif ($act === 'ngung') {
        if (post_str('xac_nhan') !== '1') { flash('err', 'Hãy đánh dấu vào ô xác nhận trước khi ngừng thuê.'); redirect('admin/goidichvu.php'); }
        $r = control_call('POST', 'ngung', ['xac_nhan' => true]);
    }
    else redirect('admin/goidichvu.php');
    if ($r === null) flash('err', 'Chưa kết nối được trang quản lý dịch vụ. Vui lòng thử lại sau.');
    elseif (isset($r['loi'])) flash('err', $r['loi']);
    elseif ($act === 'nang_cap') { write_log('Đặt nâng cấp dịch vụ', $r['hoa_don']['so'], $r['hoa_don']['mo_ta']); flash('ok', "Đã lập hóa đơn {$r['hoa_don']['so']}. Hệ thống nâng cấp sau khi nhận được thanh toán."); }
    elseif ($act === 'ha_cap') { write_log('Hạ cấp dịch vụ', null, $r['mo_ta']); flash('ok', 'Đã nhận yêu cầu hạ cấp. Trang web sẽ gián đoạn vài phút khi máy đổi cấu hình.'); }
    elseif ($act === 'ngung') { write_log('Ngừng thuê dịch vụ'); flash('ok', 'Đã ghi nhận ngừng thuê.'); }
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
echo service_warning($k);
$ngung = !empty($k['xoa_sau']);

if ($hc = $d['ha_cap'] ?? null) echo $hc['trang_thai'] === 'loi' ? '<div class="alert err" role="alert">Hạ cấp chưa thành công (' . e($hc['mo_ta']) . '), vẫn giữ mức đang thuê. Vui lòng thử lại hoặc liên hệ nhà cung cấp.</div>'
    : '<div class="alert ok" role="status">Đang hạ cấp: ' . e($hc['mo_ta']) . '. Trang web có thể gián đoạn vài phút.</div>';

// Hóa đơn chờ trả hiện trước tiên, kèm mã QR
foreach ($d['hoa_don'] as $h) if ($h['trang_thai'] === 'cho_tt') {
    echo panel("Chờ thanh toán · {$h['so']}", '<p>' . e($h['mo_ta']) . '</p>' . ($h['qr']
        ? '<div class="qr"><img alt="Mã QR chuyển khoản ' . e($h['so']) . '" src="data:image/svg+xml;base64,' . base64_encode($h['qr']) . '"><dl class="info"><dt>Số tài khoản</dt><dd>' . e($d['ngan_hang']['stk']) . '</dd><dt>Chủ tài khoản</dt><dd>' . e($d['ngan_hang']['ten'])
            . '</dd><dt>Số tiền</dt><dd>' . e($tien($h['so_tien'])) . '</dd><dt>Nội dung</dt><dd>' . e($h['so']) . '</dd></dl></div>'
        : '<p>Số tiền: <b>' . e($tien($h['so_tien'])) . '</b>. Vui lòng liên hệ nhà cung cấp để nhận thông tin chuyển khoản.</p>')
        . ($h['loai'] === 'nang_cap' ? action_button('huy', ['so' => $h['so']], 'Hủy yêu cầu', 'btn sm ghost', "Hủy hóa đơn {$h['so']}?") : ''));
}

echo '<div class="cols">' . panel('Mức sử dụng', usage_panel($d['su_dung'], false))
    . panel('Đang thuê', '<dl class="info">' . implode('', array_map(fn($m) => '<dt>' . e($m['ten']) . '</dt><dd>' . e($m['hien_tai']['mo_ta'] ?? '—') . '</dd>', $d['muc'])) . '<dt>Giá mỗi tháng</dt><dd><b>' . e($tien($d['gia_thang'])) . '</b></dd><dt>Kỳ hiện tại</dt><dd>'
        . e(fmt_date($k['ky_tu']) . ' – ' . fmt_date($k['ky_den'])) . '</dd><dt>Phiên bản</dt><dd>' . e(APP_VERSION) . '</dd></dl>') . '</div>';

if (!$ngung) {
foreach ($d['muc'] as $loai => $m) echo panel('Nâng cấp ' . mb_strtolower($m['ten']), table(['Mức', 'Cấu hình', 'Giá mỗi tháng', 'Trả ngay cho kỳ này', ''], array_map(fn($x) => [e($x['ten']), e($x['mo_ta']), e($tien($x['gia_thang'])), '<b>' . e($tien($x['tra_ngay'])) . '</b>',
    action_button('nang_cap', ['loai' => $loai, 'ma' => $x['ma']], 'Nâng cấp', 'btn sm', "Lập hóa đơn {$tien($x['tra_ngay'])} để nâng lên {$x['mo_ta']}?")], $m['cao_hon']), 'Bạn đang dùng mức cao nhất.'));

$xuong = [];
foreach ($d['muc'] as $loai => $m) foreach ($m['thap_hon'] ?? [] as $x) $xuong[] = [e($m['ten']), e($x['ten']) . '<br><small class="note">' . e($x['mo_ta']) . '</small>', e($tien($x['gia_thang'])), '<span class="note">' . e($x['luu_y']) . '</span>',
    $x['khong_vua'] ? '<span class="note">Liên hệ nhà cung cấp</span>' : action_button('ha_cap', ['loai' => $loai, 'ma' => $x['ma']], 'Hạ cấp', 'btn sm ghost', "Hạ {$m['ten']} xuống {$x['mo_ta']}? " . ($x['luu_y'] !== '' ? $x['luu_y'] . ' ' : '') . 'Trang web sẽ gián đoạn vài phút. Không hoàn tiền kỳ đang dùng.')];
echo panel('Hạ cấp', table(['Tài nguyên', 'Mức mới', 'Giá mỗi tháng', 'Lưu ý', ''], $xuong, 'Bạn đang dùng mức thấp nhất.'));
}

$tt = function ($h) {
    if ($h['trang_thai'] === 'cho_tt') return tag('Chờ thanh toán', 'y');
    if ($h['trang_thai'] === 'da_huy') return tag('Đã hủy');
    if ($h['loai'] === 'hang_thang') return tag('Đã thanh toán', 'g');
    return match ($h['tien_trinh']) { 'xong' => tag('Đã nâng cấp', 'g'), 'loi' => tag('Đã thanh toán · nhà cung cấp đang xử lý', 'y'), default => tag('Đã thanh toán · đang nâng cấp', 'y') };
};
echo panel('Hóa đơn', table(['Số', 'Ngày', 'Nội dung', 'Số tiền', 'Trạng thái'], array_map(fn($h) => [e($h['so']), e(fmt_date($h['tao_luc'])), e($h['mo_ta']), e($tien($h['so_tien'])), $tt($h)], $d['hoa_don']), 'Chưa có hóa đơn.'));
if (!$ngung) echo panel('Ngừng thuê dịch vụ', '<div class="alert err">Website tắt ngay sau khi ngừng thuê và hóa đơn đang chờ bị hủy. Sau 30 ngày, toàn bộ dữ liệu (tài khoản, lớp học, điểm, bài giảng, bài tập) bị xóa hẳn, không lấy lại được. Hãy <a href="' . e(url('admin/xuat.php')) . '">xuất dữ liệu</a> trước.</div>'
    . '<form method="post" onsubmit="return confirm(\'Ngừng thuê dịch vụ? Website sẽ tắt ngay.\')">' . csrf_field() . '<input type="hidden" name="action" value="ngung">'
    . '<p><label><input type="checkbox" name="xac_nhan" value="1" required style="width:auto"> Tôi hiểu dữ liệu sẽ bị xóa sau 30 ngày</label></p>'
    . '<button class="btn" type="submit">Ngừng thuê</button></form>');
render_footer();
