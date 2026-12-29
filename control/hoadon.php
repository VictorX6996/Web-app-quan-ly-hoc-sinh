<?php
// Hóa đơn: danh sách, chi tiết kèm mã QR, xác nhận đã nhận tiền, hủy.
require __DIR__ . '/lib/boot.php';
$me = require_operator();
if (is_post()) {
    $id = (int)post_int('id'); $h = invoice_get($id);
    if ($h && post_str('action') === 'da_nhan' && ($r = guarded(fn() => invoice_paid($id, (int)$me['id']))) !== null) flash(...($r ? ['ok', "Đã xác nhận hóa đơn {$h['so']}." . ($h['loai'] === 'nang_cap' ? ' Việc nâng cấp đã vào hàng đợi.' : ' Đã gia hạn dịch vụ.')] : ['err', "Hóa đơn {$h['so']} đã được xử lý trước đó."]));
    if ($h && post_str('action') === 'huy') flash(...(invoice_cancel($id, (int)$me['id']) ? ['ok', "Đã hủy {$h['so']}."] : ['err', 'Chỉ hủy được hóa đơn nâng cấp chưa thanh toán.']));
    redirect('hoadon.php' . ($h ? "?id=$id" : ''));
}
$h = ($id = get_int('id')) ? q_one('SELECT h.*, k.ma, k.ten FROM hoa_don h JOIN khach k ON k.id = h.khach_id WHERE h.id = ?', [$id]) : null;
ct_header($h ? 'Hóa đơn ' . $h['so'] : 'Hóa đơn', 'hoadon.php');
if ($h) {
    echo page_head('Hóa đơn ' . $h['so']);
    echo panel('Chi tiết', '<dl class="info"><dt>Khách</dt><dd><a href="' . e(url('khach.php?ma=' . $h['ma'])) . '">' . e($h['ten']) . '</a></dd><dt>Nội dung</dt><dd>' . e($h['mo_ta']) . '</dd><dt>Số tiền</dt><dd>' . e(money((int)$h['so_tien'])) . '</dd><dt>Trạng thái</dt><dd>' . ct_tag('hd', $h['trang_thai'])
        . ($h['tra_luc'] ? ' lúc ' . e(date('H:i d/m/Y', strtotime($h['tra_luc']))) : '') . '</dd></dl>');
    if ($h['trang_thai'] === 'cho_tt') echo panel('Thanh toán', pay_box($h) . '<p>' . action_button('da_nhan', ['id' => $h['id']], 'Đã nhận tiền', 'btn', 'Xác nhận tài khoản ngân hàng đã nhận ' . money((int)$h['so_tien']) . " với nội dung {$h['so']}?") . ' '
        . ($h['loai'] === 'nang_cap' ? action_button('huy', ['id' => $h['id']], 'Hủy hóa đơn', 'btn ghost', "Hủy {$h['so']}?") : '') . '</p>');
} else {
    $tt = isset(CT_LABEL['hd'][get_str('tt')]) ? get_str('tt') : '';
    echo page_head('Hóa đơn') . '<div class="tools">' . implode(' ', array_map(fn($k, $t) => '<a class="btn sm' . ($k === $tt ? '' : ' ghost') . '" href="' . e(url('hoadon.php' . ($k ? "?tt=$k" : ''))) . '">' . e($t) . '</a>', ['', ...array_keys(CT_LABEL['hd'])], ['Tất cả', ...array_column(CT_LABEL['hd'], 0)])) . '</div>';
    echo panel('Danh sách', table(['Số', 'Khách', 'Nội dung', 'Số tiền', 'Ngày lập', 'Trạng thái'], array_map(fn($h) => ['<a href="' . e(url('hoadon.php?id=' . $h['id'])) . '">' . e($h['so']) . '</a>', e(ma_hien($h['ma'])), e($h['mo_ta']), e(money((int)$h['so_tien'])), e(fmt_date($h['tao_luc'])), ct_tag('hd', $h['trang_thai'])],
        q_all("SELECT h.*, k.ma FROM hoa_don h JOIN khach k ON k.id = h.khach_id WHERE ? = '' OR h.trang_thai = ? ORDER BY h.id DESC LIMIT 200", [$tt, $tt])), 'Chưa có hóa đơn.'));
}
ct_footer();
