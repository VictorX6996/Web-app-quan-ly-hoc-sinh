<?php
// Đăng ký mới gửi từ trang giới thiệu: tạo khách từ đăng ký, hoặc bỏ qua.
require __DIR__ . '/lib/boot.php';
require_operator();
if (is_post()) {
    if (post_str('action') === 'bo' && registration_done((int)post_int('id'), 'bo')) { audit('Bỏ đăng ký', '#' . post_int('id')); flash('ok', 'Đã bỏ đăng ký.'); }
    redirect('dangky.php');
}
$tt = ['moi' => ['Chờ xử lý', 'y'], 'da_tao' => ['Đã tạo khách', 'g'], 'bo' => ['Đã bỏ', '']];
ct_header('Đăng ký mới', 'dangky.php');
echo page_head('Đăng ký mới') . '<p class="note">Trung tâm gửi từ <a href="' . e(url('gioithieu.php')) . '" target="_blank" rel="noopener">trang giới thiệu</a>. Liên hệ xác nhận rồi bấm Tạo khách.</p>';
echo panel('Danh sách', table(['Lúc', 'Trung tâm', 'Liên hệ', 'Gói', 'Khu vực', 'Trạng thái', ''], array_map(fn($d) => [e(date('H:i d/m', strtotime($d['tao_luc']))), e($d['ten']),
    e($d['dien_thoai']) . ($d['email'] ? '<br><small class="note">' . e($d['email']) . '</small>' : ''), $d['goi'] === 'tuy_chinh'
        ? 'Tùy chỉnh<br><small class="note">' . e(implode(' · ', array_map(fn($l) => isset(prices($l)[$d[MUC_COT[$l]]]) ? spec_text(prices($l)[$d[MUC_COT[$l]]]) : '—', array_keys(MUC_COT)))) . '</small>'
        : e(GOI[$d['goi']]['ten'] ?? $d['goi']), e(region_text($d['khu_vuc'])), tag(...$tt[$d['trang_thai']]),
    $d['trang_thai'] === 'moi' ? '<a class="btn sm" href="' . e(url('khach.php?dk=' . $d['id'])) . '">Tạo khách</a> ' . action_button('bo', ['id' => $d['id']], 'Bỏ', 'btn sm ghost', "Bỏ đăng ký của {$d['ten']}?") : ''],
    q_all("SELECT * FROM dang_ky ORDER BY trang_thai = 'moi' DESC, id DESC LIMIT 50")), 'Chưa có đăng ký.'));
ct_footer();
