<?php
// Xuất Excel cho giáo viên: chỉ lớp mình phụ trách (kể cả lớp đã kết thúc), không kèm thông tin liên lạc của học sinh.
// Dùng chung truy vấn với trang xuất của quản trị viên (includes/export.php); mọi lần xuất được ghi nhật ký.
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/export.php';
// Chỉ giáo viên được vào
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

// Tải lại tệp do chính mình đã xuất
if ($id = get_int('tai')) export_send($id, (int)$u['id'], 'giaovien/xuat.php');

// Lớp mình phụ trách (cả lớp đã kết thúc)
$classes = array_column(q_all("SELECT id, CONCAT(ma, ' · ', ten, IF(trang_thai = 'ket_thuc', ' (đã kết thúc)', '')) t FROM lop_hoc
                               WHERE giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc','ket_thuc')
                               ORDER BY trang_thai = 'ket_thuc', ma", [$gv]), 't', 'id');

// Bộ lọc: lớp (mặc định lớp đầu tiên), từ ngày, đến ngày
$f = [
    'lop' => is_post() ? post_int('lop') : (get_int('lop') ?? (array_key_first($classes) ?: null)),
    'tu'  => is_post() ? post_str('tu', 10) : '',
    'den' => is_post() ? post_str('den', 10) : '',
];
if (!valid_date($f['tu'])) $f['tu'] = '';
if (!valid_date($f['den'])) $f['den'] = '';

// Các mục dữ liệu: khóa => [tên sheet, mô tả, hàm lấy dữ liệu trong includes/export.php]
$DATASETS = [
    'dk' => ['Danh sách lớp', 'Mã, họ tên, ngày vào lớp, trạng thái', 'export_roster'],
    'dd' => ['Điểm danh & chuyên cần', 'Có mặt, đi muộn, vắng theo học sinh (buổi đã chốt)', 'export_attendance'],
    'kq' => ['Điểm kiểm tra', 'Điểm 4 kỹ năng các đợt đã công bố', 'export_tests'],
    'bt' => ['Điểm bài tập', 'Tình trạng nộp, điểm và nhận xét từng bài', 'export_homework'],
];

$errors = [];
// Mục được chọn (mặc định tất cả); bấm Xuất thì kiểm tra, tạo mỗi mục một sheet, lưu tệp rồi tải về
$picked = is_post() ? array_values(array_intersect(array_keys($DATASETS), (array)($_POST['muc'] ?? []))) : array_keys($DATASETS);
if (is_post()) {
    csrf_check();
    if (!$f['lop'] || !isset($classes[$f['lop']])) $errors[] = 'Chọn lớp bạn phụ trách.';
    if (!$picked) $errors[] = 'Chọn ít nhất một mục dữ liệu để xuất.';
    if ($f['tu'] && $f['den'] && $f['tu'] > $f['den']) $errors[] = 'Ngày "từ" phải trước ngày "đến".';
    if (!$errors) {
        $sheets = [];
        foreach ($picked as $k) $sheets[$DATASETS[$k][0]] = $DATASETS[$k][2]($f, $gv);
        redirect('giaovien/xuat.php?tai=' . export_save($sheets, export_filter_text($f)));
    }
}

// 10 lần xuất gần nhất của mình
$history = q_all('SELECT * FROM lich_su_xuat WHERE tai_khoan_id = ? ORDER BY id DESC LIMIT 10', [$u['id']]);

// Hiển thị: bảng chọn mục, bộ lọc, nút Xuất và lịch sử
render_header('Xuất thông tin', 'giaovien/xuat.php');
echo page_head('Xuất thông tin');
echo errors_html($errors);
if (!$classes) {
    echo panel('Chưa có lớp', '<p class="empty">Bạn chưa phụ trách lớp nào.</p>');
    render_footer();
    exit;
}
echo '<form method="post" novalidate>' . csrf_field() . '<div class="cols">';
echo panel('Dữ liệu cần xuất', table(['', 'Dữ liệu', 'Nội dung'], array_map(fn($k) => [
    '<input type="checkbox" name="muc[]" value="' . $k . '" id="m_' . $k . '" style="width:auto"' . (in_array($k, $picked, true) ? ' checked' : '') . '>',
    '<label for="m_' . $k . '" style="margin:0;font-size:14px">' . e($DATASETS[$k][0]) . '</label>', e($DATASETS[$k][1]),
], array_keys($DATASETS))));
echo panel('Bộ lọc & xuất', '<div class="form" style="border:0;padding:0;grid-template-columns:1fr">'
    . select_field('lop', 'Lớp', $classes, $f['lop'])
    . input_field('tu', 'Từ ngày', $f['tu'], ['type' => 'date'])
    . input_field('den', 'Đến ngày', $f['den'], ['type' => 'date'])
    . '<div class="tools" style="margin:0"><button class="btn" type="submit">Xuất</button></div>'
    . '</div>');
echo '</div></form>';

echo panel('Lịch sử', table(['Thời gian', 'Dữ liệu', 'Tệp', 'Tải lại'], array_map(fn($h) => [
    e(fmt_date($h['thoi_gian'], 'd/m H:i')), e($h['du_lieu']), e($h['ten_tep']),
    is_file(EXPORT_DIR . '/' . basename($h['ten_tep'])) ? '<a class="btn sm ghost" href="?tai=' . $h['id'] . '">Tải xuống</a>' : '<span class="note">Đã xóa</span>',
], $history), 'Chưa xuất tệp nào.'));
render_footer();
