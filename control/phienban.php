<?php
// Phiên bản phần mềm: tiến độ cập nhật từng khách; đợt bị dừng thì phát hành tiếp sau khi xử lý.
require __DIR__ . '/lib/boot.php';
require_operator();
if (is_post()) {
    if (post_str('action') === 'tiep') guarded(function () { $v = post_str('ma', 40); if (!q_val("SELECT 1 FROM phien_ban WHERE ma = ? AND trang_thai = 'loi'", [$v])) throw new DomainException('Không có đợt phát hành bị dừng này.'); rollout_start($v); audit('Phát hành tiếp', $v); flash('ok', "Đang phát hành tiếp $v."); });
    redirect('phienban.php');
}
ct_header('Phiên bản', 'phienban.php');
echo page_head('Phiên bản') . '<p class="note">Mỗi lần push lên nhánh main, GitHub Actions kiểm thử, đóng gói rồi phát hành. Từng khách được sao lưu, cập nhật và kiểm tra; khách nào lỗi thì tự quay về bản cũ và đợt phát hành dừng lại.</p>';
echo panel('Các đợt phát hành', table(['Phiên bản', 'Bắt đầu', 'Trạng thái', 'Ghi chú', ''], array_map(fn($r) => [e($r['ma']), e(date('H:i d/m/Y', strtotime($r['tao_luc']))), ct_tag('pb', $r['trang_thai']), '<span class="note">' . e($r['ghi_chu']) . '</span>',
    $r['trang_thai'] === 'loi' ? action_button('tiep', ['ma' => $r['ma']], 'Phát hành tiếp') : ''], q_all('SELECT * FROM phien_ban ORDER BY id DESC LIMIT 30')), 'Chưa phát hành phiên bản nào.'));
echo panel('Phiên bản từng khách', table(['Khách', 'Phiên bản', 'Cấu trúc database', 'Tín hiệu cuối'], array_map(fn($k) => [e(ma_hien($k['ma'])), e($k['phien_ban'] ?? '—'), e($k['csdl'] ?? '—'), e(fmt_date($k['nhip_cuoi'], 'H:i d/m/Y'))], q_all('SELECT * FROM khach ORDER BY ma'))));
ct_footer();
