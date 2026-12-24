<?php
// Xuất Excel: mỗi mục dữ liệu được chọn thành một sheet trong cùng một tệp .xlsx.
// Tệp lưu trong exports/ (chặn truy cập trực tiếp), tải lại qua trang này; mọi lần xuất được ghi nhật ký.
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/export.php';
// Chỉ quản trị viên được vào
$u = require_role('admin');

// Tải lại một tệp đã xuất trước đó
if ($id = get_int('tai')) export_send($id, null, 'admin/xuat.php');

/* ---------- Bộ lọc ---------- */
$f = [
    'lop' => is_post() ? post_int('lop') : get_int('lop'),
    'tu'  => is_post() ? post_str('tu', 10) : get_str('tu', 10),
    'den' => is_post() ? post_str('den', 10) : get_str('den', 10),
];
// Bỏ ngày không hợp lệ
if (!valid_date($f['tu'])) $f['tu'] = '';
if (!valid_date($f['den'])) $f['den'] = '';

// Định dạng ngày dd/mm/yyyy cho ô Excel
$d = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '';

/** Các mục dữ liệu: khóa => [tên sheet, mô tả, hàm trả về [tiêu đề, các dòng]] */
$DATASETS = [
    'hs' => ['Học sinh', 'Mã, họ tên, ngày sinh, liên hệ, trạng thái', function () use ($d) {
        $rows = q_all("SELECT h.*, (SELECT GROUP_CONCAT(l.ma ORDER BY l.ma SEPARATOR ', ') FROM dang_ky dk JOIN lop_hoc l ON l.id = dk.lop_hoc_id
                                     WHERE dk.hoc_sinh_id = h.id AND dk.trang_thai = 'hieu_luc') lop FROM hoc_sinh h ORDER BY h.ma");
        return [['Mã', 'Họ tên', 'Ngày sinh', 'Điện thoại', 'Email', 'Người liên hệ', 'Số liên hệ', 'Trạng thái', 'Lớp đang học'],
            array_map(fn($r) => [$r['ma'], $r['ho_ten'], $d($r['ngay_sinh']), $r['dien_thoai'], $r['email'], $r['nguoi_lien_he'], $r['sdt_lien_he'],
                label('hs', $r['trang_thai']), $r['lop']], $rows), [10, 24, 12, 13, 24, 18, 13, 12, 18]];
    }],
    'gv' => ['Giáo viên', 'Mã, họ tên, chuyên môn, trạng thái', function () {
        $rows = q_all("SELECT g.*, (SELECT COUNT(*) FROM lop_hoc l WHERE l.giao_vien_id = g.id AND l.trang_thai IN ('cho_lich','dang_hoc')) so_lop FROM giao_vien g ORDER BY g.ma");
        return [['Mã', 'Họ tên', 'Điện thoại', 'Email', 'Chuyên môn', 'Trạng thái', 'Lớp đang phụ trách'],
            array_map(fn($r) => [$r['ma'], $r['ho_ten'], $r['dien_thoai'], $r['email'], $r['chuyen_mon'], label('gv', $r['trang_thai']), (int)$r['so_lop']], $rows),
            [10, 24, 13, 26, 20, 12, 18]];
    }],
    'lop' => ['Lớp học', 'Lớp, khóa học, giáo viên, sĩ số, trạng thái', function () use ($f, $d) {
        $rows = q_all("SELECT l.*, k.ten ten_khoa, g.ho_ten ten_gv,
                              (SELECT COUNT(*) FROM dang_ky dk WHERE dk.lop_hoc_id = l.id AND dk.trang_thai = 'hieu_luc') si_so
                       FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id LEFT JOIN giao_vien g ON g.id = l.giao_vien_id
                       WHERE (? IS NULL OR l.id = ?) ORDER BY l.ma", [$f['lop'], $f['lop']]);
        return [['Mã lớp', 'Tên lớp', 'Khóa học', 'Giáo viên', 'Sĩ số', 'Tối thiểu', 'Tối đa', 'Bắt đầu', 'Kết thúc', 'Trạng thái'],
            array_map(fn($r) => [$r['ma'], $r['ten'], $r['ten_khoa'], $r['ten_gv'],
                (int)$r['si_so'], (int)$r['si_so_toi_thieu'], (int)$r['si_so_toi_da'], $d($r['ngay_bat_dau']), $d($r['ngay_ket_thuc']), label('lop', $r['trang_thai'])], $rows),
            [10, 24, 20, 22, 8, 10, 8, 12, 12, 12]];
    }],
    'dk' => ['Danh sách theo lớp', 'Học sinh theo lớp, ngày hiệu lực', fn() => export_roster($f)],
    'dd' => ['Điểm danh & chuyên cần', 'Tỷ lệ chuyên cần theo lớp (buổi đã chốt)', fn() => export_attendance($f)],
    'kq' => ['Kết quả học tập', 'Điểm 4 kỹ năng đã công bố', fn() => export_tests($f)],
];

/* ---------- Xuất ---------- */
$errors = [];
// Các mục được chọn (mặc định Học sinh, Giáo viên); bấm Xuất thì kiểm tra, tạo mỗi mục một sheet, lưu tệp rồi tải về
$picked = is_post() ? array_values(array_intersect(array_keys($DATASETS), (array)($_POST['muc'] ?? []))) : ['hs', 'gv'];
if (is_post()) {
    csrf_check();
    if (!$picked) $errors[] = 'Chọn ít nhất một mục dữ liệu để xuất.';
    if ($f['tu'] && $f['den'] && $f['tu'] > $f['den']) $errors[] = 'Ngày "từ" phải trước ngày "đến".';
    if (!$errors) {
        $sheets = [];
        foreach ($picked as $k) $sheets[$DATASETS[$k][0]] = $DATASETS[$k][2]();
        $id = export_save($sheets, export_filter_text($f));
        redirect('admin/xuat.php?tai=' . $id);
    }
}

/* ---------- Giao diện ---------- */
$counts = [];
// Đếm số dòng của từng mục, danh sách lớp để lọc, 15 lần xuất gần nhất
foreach ($DATASETS as $k => $ds) $counts[$k] = count($ds[2]()[1]);
$f = ['lop' => $f['lop'], 'tu' => $f['tu'], 'den' => $f['den']];
$classes = array_column(q_all("SELECT id, CONCAT(ma, ' · ', ten) t FROM lop_hoc ORDER BY trang_thai IN ('ket_thuc','da_huy'), ma"), 't', 'id');
$history = q_all('SELECT x.*, t.ten_dang_nhap FROM lich_su_xuat x LEFT JOIN tai_khoan t ON t.id = x.tai_khoan_id ORDER BY x.id DESC LIMIT 15');

// Hiển thị: bảng chọn mục dữ liệu, bộ lọc và nút Xuất
render_header('Xuất thông tin', 'admin/xuat.php');
echo page_head('Xuất thông tin');
echo errors_html($errors);
echo '<form method="post" novalidate>' . csrf_field() . '<div class="cols">';
echo panel('Dữ liệu cần xuất', table(['', 'Dữ liệu', 'Nội dung', 'Số dòng'], array_map(fn($k) => [
    '<input type="checkbox" name="muc[]" value="' . $k . '" id="m_' . $k . '" style="width:auto"' . (in_array($k, $picked, true) ? ' checked' : '') . '>',
    '<label for="m_' . $k . '" style="margin:0;font-size:14px">' . e($DATASETS[$k][0]) . '</label>', e($DATASETS[$k][1]), e($counts[$k]),
], array_keys($DATASETS))));
echo panel('Bộ lọc & xuất', '<div class="form" style="border:0;padding:0;grid-template-columns:1fr">'
    . select_field('lop', 'Lớp', $classes, $f['lop'], ['placeholder' => 'Tất cả lớp'])
    . input_field('tu', 'Từ ngày', $f['tu'], ['type' => 'date'])
    . input_field('den', 'Đến ngày', $f['den'], ['type' => 'date'])
    . '<div class="tools" style="margin:0"><button class="btn" type="submit">Xuất</button></div>'
    . '</div>');
echo '</div></form>';

// Lịch sử xuất, tải lại tệp còn trên máy chủ
echo panel('Lịch sử', table(['Thời gian', 'Người xuất', 'Dữ liệu', 'Tệp', 'Tải lại'], array_map(fn($h) => [
    e(fmt_date($h['thoi_gian'], 'd/m H:i')), e($h['ten_dang_nhap'] ?? '—'), e($h['du_lieu']), e($h['ten_tep']),
    is_file(EXPORT_DIR . '/' . basename($h['ten_tep'])) ? '<a class="btn sm ghost" href="?tai=' . $h['id'] . '">Tải xuống</a>' : '<span class="note">Đã xóa</span>',
], $history), 'Chưa xuất tệp nào.'));
render_footer();
