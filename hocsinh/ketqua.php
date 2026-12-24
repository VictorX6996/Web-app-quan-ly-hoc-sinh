<?php
// Điểm danh & điểm của học sinh. Chỉ hiện điểm danh đã chốt và kết quả đã công bố.
require dirname(__DIR__) . '/includes/bootstrap.php';
// Chỉ học sinh được vào
$u = require_role('hocsinh');
$hs = (int)$u['hoc_sinh_id'];

// Chuyên cần theo lớp: (có mặt + đi muộn) / số buổi đã chốt mà học sinh có nghĩa vụ tham gia
$byClass = q_all("SELECT l.ma, l.ten, COUNT(*) tong, SUM(dd.trang_thai = 'co_mat') co_mat, SUM(dd.trang_thai = 'di_muon') di_muon,
                         SUM(dd.trang_thai = 'vang_co_phep') vang_cp, SUM(dd.trang_thai = 'vang_khong_phep') vang_kp
                  FROM diem_danh dd JOIN dang_ky d ON d.id = dd.dang_ky_id JOIN buoi_hoc b ON b.id = dd.buoi_hoc_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                  WHERE d.hoc_sinh_id = ? AND b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy'
                  GROUP BY l.id ORDER BY MAX(b.ngay) DESC", [$hs]);

// Điểm danh từng buổi đã chốt (mới nhất trước)
$attendance = q_all("SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, b.noi_dung, l.ma ma_lop, dd.trang_thai, dd.ghi_chu
                     FROM diem_danh dd JOIN dang_ky d ON d.id = dd.dang_ky_id JOIN buoi_hoc b ON b.id = dd.buoi_hoc_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                     WHERE d.hoc_sinh_id = ? AND b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy'
                     ORDER BY b.ngay DESC, b.gio_bat_dau DESC", [$hs]);

// Bảng điểm: điểm kiểm tra đã công bố (band 1–9, giáo viên công bố) + điểm bài tập đã chấm (thang 10, giáo viên lớp chấm)
$scores = q_all("SELECT t.ten, t.ngay, t.cong_bo_luc, l.ma ma_lop, k.nghe, k.noi, k.doc, k.viet, k.trung_binh, k.nhan_xet,
                        COALESCE(tk.ho_ten, gl.ho_ten) nguoi
                 FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id JOIN dang_ky d ON d.id = k.dang_ky_id JOIN lop_hoc l ON l.id = t.lop_hoc_id
                 LEFT JOIN tai_khoan tk ON tk.id = t.cong_bo_boi LEFT JOIN giao_vien gl ON gl.id = l.giao_vien_id
                 WHERE d.hoc_sinh_id = ? AND t.trang_thai = 'cong_bo'", [$hs]);

// Điểm bài tập đã chấm
$homework = q_all("SELECT bt.tieu_de, l.ma ma_lop, n.nop_luc, n.cham_luc, n.diem, n.nhan_xet, g.ho_ten nguoi FROM bai_nop n
                   JOIN bai_tap bt ON bt.id = n.bai_tap_id JOIN lop_hoc l ON l.id = bt.lop_hoc_id LEFT JOIN giao_vien g ON g.id = bt.giao_vien_id
                   WHERE n.hoc_sinh_id = ? AND n.diem IS NOT NULL", [$hs]);


// Hiển thị trang: tỷ lệ chuyên cần từng lớp
render_header('Điểm danh & điểm', 'hocsinh/ketqua.php');
echo page_head('Điểm danh & điểm');

if ($byClass) {
    echo stats(array_map(fn($c) => [round(($c['co_mat'] + $c['di_muon']) * 100 / $c['tong']) . '%', "Chuyên cần {$c['ma']} · {$c['tong']} buổi"], $byClass));
}

$fmtD = fn($v) => $v === null ? '—' : number_format((float)$v, 1);
// Lọc bảng điểm: tất cả / điểm kiểm tra / điểm bài tập
$loai = in_array($_GET['loai'] ?? '', ['kt', 'bt'], true) ? $_GET['loai'] : '';
if ($loai === 'bt') $scores = [];
if ($loai === 'kt') $homework = [];
// Gộp điểm kiểm tra và điểm bài tập vào một bảng, sắp xếp mới nhất trước
$grades = [];
foreach ($scores as $t) $grades[] = [$t['ngay'] ?: substr($t['cong_bo_luc'], 0, 10), [
    e(fmt_date($t['ngay'] ?: $t['cong_bo_luc'])), tag('Kiểm tra', 'g'),
    '<div class="td-wrap">' . e($t['ten']) . '<br><span class="note">Nghe ' . $fmtD($t['nghe']) . ' · Nói ' . $fmtD($t['noi'])
        . ' · Đọc ' . $fmtD($t['doc']) . ' · Viết ' . $fmtD($t['viet']) . '</span></div>',
    e($t['ma_lop']), '<b>' . $fmtD($t['trung_binh']) . '</b><span class="note">/9</span>',
    '<div class="td-wrap">' . e($t['nhan_xet'] ?? '—') . '</div>',
    e($t['nguoi'] ?? '—') . '<br><span class="note">Công bố ' . e(fmt_date($t['cong_bo_luc'], 'd/m/Y')) . '</span>',
]];
foreach ($homework as $h) $grades[] = [substr($h['cham_luc'] ?: $h['nop_luc'], 0, 10), [
    e(fmt_date($h['cham_luc'] ?: $h['nop_luc'])), tag('Bài tập'),
    '<div class="td-wrap">' . e($h['tieu_de']) . '</div>', e($h['ma_lop']),
    '<b>' . $fmtD($h['diem']) . '</b><span class="note">/10</span>',
    '<div class="td-wrap">' . e($h['nhan_xet'] ?? '—') . '</div>',
    e($h['nguoi'] ?? '—') . ($h['cham_luc'] ? '<br><span class="note">Chấm ' . e(fmt_date($h['cham_luc'], 'd/m/Y')) . '</span>' : ''),
]];
usort($grades, fn($a, $b) => strcmp($b[0], $a[0]));

// Ô chọn loại điểm và bảng điểm
$filter = '<form method="get" class="tools" style="margin:0 0 12px"><select name="loai" aria-label="Chọn loại điểm" onchange="this.form.submit()">';
foreach (['' => 'Tất cả điểm', 'kt' => 'Điểm kiểm tra', 'bt' => 'Điểm bài tập'] as $k => $t) $filter .= '<option value="' . $k . '"' . ($k === $loai ? ' selected' : '') . '>' . $t . '</option>';
$filter .= '</select><noscript><button class="btn sm ghost">Xem</button></noscript></form>';
echo panel('Bảng điểm', $filter
    . '<div class="scroll-box">' . table(['Ngày', 'Loại', 'Bài', 'Lớp', 'Điểm', 'Nhận xét', 'Giáo viên'], array_column($grades, 1), ['' => 'Chưa có điểm nào.', 'kt' => 'Chưa có điểm kiểm tra được công bố.', 'bt' => 'Chưa có bài tập được chấm.'][$loai]) . '</div>');

// Bảng điểm danh từng buổi
echo panel('Điểm danh', '<div class="scroll-box">' . table(['Buổi', 'Lớp', 'Trạng thái', 'Ghi chú'], array_map(fn($a) => [
    e(thu_ngay($a['ngay'])) . ($a['noi_dung'] ? '<br><span class="note">' . e($a['noi_dung']) . '</span>' : ''),
    e($a['ma_lop']), status_tag('dd', $a['trang_thai']), e($a['ghi_chu'] ?? ''),
], $attendance), 'Chưa có buổi nào được chốt điểm danh.') . '</div>');

if ($byClass) {
    // Bảng chi tiết chuyên cần theo lớp
    echo panel('Chi tiết chuyên cần', table(['Lớp', 'Số buổi', 'Có mặt', 'Trong đó đi muộn', 'Vắng có phép', 'Vắng không phép'], array_map(fn($c) => [
        e($c['ma'] . ' · ' . $c['ten']), e($c['tong']), e($c['co_mat'] + $c['di_muon']), e($c['di_muon']), e($c['vang_cp']), e($c['vang_kp']),
    ], $byClass)));
}
render_footer();
