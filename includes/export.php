<?php
// Phần xuất Excel dùng chung cho quản trị viên (admin/xuat.php) và giáo viên (giaovien/xuat.php):
// cùng câu truy vấn nên số liệu hai bên luôn khớp. Mỗi hàm trả về [tiêu đề, các dòng, độ rộng cột].
// Bộ lọc $f: ['lop' => ?int, 'tu' => 'Y-m-d'|'', 'den' => 'Y-m-d'|'']; $gv khác null: chỉ lớp giáo viên đó phụ trách.
require_once APP_ROOT . '/includes/xlsx.php';

// Thư mục lưu các tệp Excel đã xuất
const EXPORT_DIR = APP_ROOT . '/exports';

// Ngày dạng dd/mm/yyyy cho ô Excel; số (hoặc ô trống) cho cột điểm
function export_d(?string $v): string { return $v ? date('d/m/Y', strtotime($v)) : ''; }
function export_num(mixed $v): ?float { return $v === null ? null : (float)$v; }

/** Điều kiện chung: lớp được chọn và phạm vi giáo viên. */
function export_scope(array $f, ?int $gv): array
{
    return ['(? IS NULL OR l.id = ?) AND (? IS NULL OR l.giao_vien_id = ?)', [$f['lop'], $f['lop'], $gv, $gv]];
}

/** Danh sách học sinh theo lớp (không kèm thông tin liên lạc). */
function export_roster(array $f, ?int $gv = null): array
{
    [$w, $p] = export_scope($f, $gv);
    $rows = q_all("SELECT l.ma, l.ten, h.ma ma_hs, h.ho_ten, dk.ngay_hieu_luc, dk.ngay_ket_thuc, dk.trang_thai
                   FROM dang_ky dk JOIN lop_hoc l ON l.id = dk.lop_hoc_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                   WHERE $w AND (? = '' OR dk.ngay_ket_thuc IS NULL OR dk.ngay_ket_thuc > ?) AND (? = '' OR dk.ngay_hieu_luc <= ?)
                   ORDER BY l.ma, h.ho_ten", array_merge($p, [$f['tu'], $f['tu'], $f['den'], $f['den']]));
    return [['Mã lớp', 'Tên lớp', 'Mã HS', 'Họ tên', 'Từ ngày', 'Đến ngày', 'Trạng thái'],
        array_map(fn($r) => [$r['ma'], $r['ten'], $r['ma_hs'], $r['ho_ten'], export_d($r['ngay_hieu_luc']), export_d($r['ngay_ket_thuc']),
            label('dk', $r['trang_thai'])], $rows),
        [10, 24, 10, 24, 12, 12, 12]];
}

/** Chuyên cần theo học sinh, chỉ tính buổi đã chốt điểm danh; đi muộn vẫn tính là có mặt. */
function export_attendance(array $f, ?int $gv = null): array
{
    [$w, $p] = export_scope($f, $gv);
    $rows = q_all("SELECT l.ma, l.ten, h.ma ma_hs, h.ho_ten, COUNT(*) tong,
                          SUM(x.trang_thai = 'co_mat') cm, SUM(x.trang_thai = 'di_muon') dm, SUM(x.trang_thai = 'vang_co_phep') vcp, SUM(x.trang_thai = 'vang_khong_phep') vkp
                   FROM diem_danh x JOIN buoi_hoc b ON b.id = x.buoi_hoc_id JOIN dang_ky dk ON dk.id = x.dang_ky_id
                   JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                   WHERE b.diem_danh_chot = 1 AND b.trang_thai <> 'da_huy' AND $w
                         AND (? = '' OR b.ngay >= ?) AND (? = '' OR b.ngay <= ?)
                   GROUP BY l.id, h.id ORDER BY l.ma, h.ho_ten", array_merge($p, [$f['tu'], $f['tu'], $f['den'], $f['den']]));
    return [['Mã lớp', 'Tên lớp', 'Mã HS', 'Họ tên', 'Số buổi', 'Có mặt', 'Trong đó đi muộn', 'Vắng có phép', 'Vắng không phép', 'Chuyên cần (%)'],
        array_map(fn($r) => [$r['ma'], $r['ten'], $r['ma_hs'], $r['ho_ten'], (int)$r['tong'], (int)$r['cm'] + (int)$r['dm'], (int)$r['dm'], (int)$r['vcp'], (int)$r['vkp'],
            round(($r['cm'] + $r['dm']) * 100 / $r['tong'], 1)], $rows),
        [10, 24, 10, 24, 9, 9, 16, 13, 15, 14]];
}

/** Điểm kiểm tra 4 kỹ năng của các đợt đã công bố. */
function export_tests(array $f, ?int $gv = null): array
{
    [$w, $p] = export_scope($f, $gv);
    $rows = q_all("SELECT l.ma, t.ten dot, t.ngay, h.ma ma_hs, h.ho_ten, k.nghe, k.noi, k.doc, k.viet, k.trung_binh, k.nhan_xet
                   FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id JOIN lop_hoc l ON l.id = t.lop_hoc_id
                   JOIN dang_ky dk ON dk.id = k.dang_ky_id JOIN hoc_sinh h ON h.id = dk.hoc_sinh_id
                   WHERE t.trang_thai = 'cong_bo' AND $w AND (? = '' OR t.ngay >= ?) AND (? = '' OR t.ngay <= ?)
                   ORDER BY l.ma, t.ngay, h.ho_ten", array_merge($p, [$f['tu'], $f['tu'], $f['den'], $f['den']]));
    return [['Mã lớp', 'Đợt kiểm tra', 'Ngày', 'Mã HS', 'Họ tên', 'Nghe', 'Nói', 'Đọc', 'Viết', 'Trung bình', 'Nhận xét'],
        array_map(fn($r) => [$r['ma'], $r['dot'], export_d($r['ngay']), $r['ma_hs'], $r['ho_ten'],
            export_num($r['nghe']), export_num($r['noi']), export_num($r['doc']), export_num($r['viet']),
            $r['trung_binh'] === null ? null : round((float)$r['trung_binh'], 1), $r['nhan_xet']], $rows),
        [10, 20, 12, 10, 24, 7, 7, 7, 7, 11, 30]];
}

/**
 * Điểm bài tập: mỗi bài tập × học sinh trong lớp vào ngày hạn nộp (kèm người đã nộp dù sau đó rời lớp).
 * Lọc ngày theo hạn nộp.
 */
function export_homework(array $f, ?int $gv = null): array
{
    [$w, $p] = export_scope($f, $gv);
    $rows = q_all("SELECT l.ma, bt.tieu_de, bt.han_nop, h.ma ma_hs, h.ho_ten, n.nop_luc, n.diem, n.nhan_xet, n.cham_luc
                   FROM bai_tap bt JOIN lop_hoc l ON l.id = bt.lop_hoc_id
                   JOIN hoc_sinh h ON h.id IN (SELECT dk.hoc_sinh_id FROM dang_ky dk WHERE dk.lop_hoc_id = bt.lop_hoc_id
                                                 AND dk.ngay_hieu_luc <= DATE(bt.han_nop) AND (dk.ngay_ket_thuc IS NULL OR dk.ngay_ket_thuc > DATE(bt.han_nop)))
                                    OR h.id IN (SELECT hoc_sinh_id FROM bai_nop WHERE bai_tap_id = bt.id)
                   LEFT JOIN bai_nop n ON n.bai_tap_id = bt.id AND n.hoc_sinh_id = h.id
                   WHERE $w AND (? = '' OR DATE(bt.han_nop) >= ?) AND (? = '' OR DATE(bt.han_nop) <= ?)
                   ORDER BY l.ma, bt.han_nop, bt.id, h.ho_ten", array_merge($p, [$f['tu'], $f['tu'], $f['den'], $f['den']]));
    $now = date('Y-m-d H:i:s');
    return [['Mã lớp', 'Bài tập', 'Hạn nộp', 'Mã HS', 'Họ tên', 'Nộp lúc', 'Tình trạng', 'Điểm', 'Nhận xét'],
        array_map(fn($r) => [$r['ma'], $r['tieu_de'], date('H:i d/m/Y', strtotime($r['han_nop'])), $r['ma_hs'], $r['ho_ten'],
            $r['nop_luc'] ? date('H:i d/m/Y', strtotime($r['nop_luc'])) : '',
            $r['nop_luc'] ? ($r['cham_luc'] ? 'Đã chấm' : 'Chờ chấm') : ($r['han_nop'] > $now ? 'Chưa nộp (còn hạn)' : 'Không nộp'),
            export_num($r['diem']), $r['nhan_xet']], $rows),
        [10, 34, 16, 10, 24, 16, 18, 7, 30]];
}

/** Ghi tệp .xlsx gồm các sheet [tên => [tiêu đề, dòng, độ rộng]], lưu lịch sử và nhật ký; trả về id lịch sử. */
function export_save(array $sheets, string $filterText): int
{
    if (!is_dir(EXPORT_DIR)) mkdir(EXPORT_DIR, 0775, true);
    // Tạo tệp Excel từ các sheet đã chuẩn bị
    $xlsx = new SimpleXlsx();
    foreach ($sheets as $name => [$head, $rows, $widths]) $xlsx->addSheet($name, $head, $rows, $widths);
    // Thêm phần ngẫu nhiên để hai lần xuất trong cùng một giây không ghi đè lên nhau
    $file = 'songka_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.xlsx';
    $xlsx->save(EXPORT_DIR . '/' . $file);
    // Lưu lịch sử xuất và ghi nhật ký
    $names = implode(', ', array_keys($sheets));
    q('INSERT INTO lich_su_xuat (tai_khoan_id, du_lieu, ten_tep) VALUES (?,?,?)', [current_user()['id'], $names, $file]);
    $id = (int)db()->lastInsertId();
    write_log('Xuất Excel', $file, $names . ($filterText ? " · $filterText" : ''));
    return $id;
}

/** Gửi lại tệp đã xuất. $ownerId khác null: chỉ tệp do tài khoản đó xuất. */
function export_send(int $id, ?int $ownerId, string $back): never
{
    $f = q_one('SELECT ten_tep FROM lich_su_xuat WHERE id = ? AND (? IS NULL OR tai_khoan_id = ?)', [$id, $ownerId, $ownerId]);
    $path = $f ? EXPORT_DIR . '/' . basename($f['ten_tep']) : '';
    if (!$f || !is_file($path)) { flash('err', 'Tệp không còn trên máy chủ.'); redirect($back); }
    // Gửi tệp về trình duyệt dưới dạng tải xuống
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/** Mô tả bộ lọc cho nhật ký. */
function export_filter_text(array $f): string
{
    return trim(($f['lop'] ? 'lớp ' . q_val('SELECT ma FROM lop_hoc WHERE id = ?', [$f['lop']]) . ' ' : '')
        . ($f['tu'] ? 'từ ' . export_d($f['tu']) . ' ' : '') . ($f['den'] ? 'đến ' . export_d($f['den']) : ''));
}
