<?php
// Quá trình học của một học sinh trong lớp giáo viên phụ trách (mở từ trang Kết quả học tập):
// chuyên cần từng buổi theo tuần, bài tập (nộp / muộn / thiếu / điểm), kết quả các đợt kiểm tra.
// Chỉ xem; giáo viên chỉ xem được học sinh từng đăng ký lớp của mình.
require dirname(__DIR__) . '/includes/bootstrap.php';
// Chỉ giáo viên được vào
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

// Lớp phải do mình phụ trách và học sinh phải từng đăng ký lớp đó, không thì quay về trang Kết quả học tập
$lop = ($id = get_int('lop')) ? q_one("SELECT * FROM lop_hoc WHERE id = ? AND giao_vien_id = ? AND trang_thai IN ('cho_lich','dang_hoc','ket_thuc')", [$id, $gv]) : null;
$hs = $lop && ($hid = get_int('hs')) ? q_one('SELECT * FROM hoc_sinh WHERE id = ? AND id IN (SELECT hoc_sinh_id FROM dang_ky WHERE lop_hoc_id = ? AND trang_thai <> \'da_huy\')', [$hid, $lop['id']]) : null;
if (!$hs) {
    flash('err', 'Không tìm thấy học sinh trong lớp bạn phụ trách.');
    redirect('giaovien/diem.php' . ($lop ? '?lop=' . $lop['id'] : ''));
}

// Các lần đăng ký của học sinh trong lớp (thường 1; có thể nhiều nếu bảo lưu rồi học lại)
$dks = q_all("SELECT * FROM dang_ky WHERE lop_hoc_id = ? AND hoc_sinh_id = ? AND trang_thai <> 'da_huy' ORDER BY ngay_hieu_luc", [$lop['id'], $hs['id']]);
$dkIds = array_column($dks, 'id');
// Học sinh có trong lớp vào ngày đó không
$inClass = function (string $ngay) use ($dks): bool {
    foreach ($dks as $d) if ($d['ngay_hieu_luc'] <= $ngay && ($d['ngay_ket_thuc'] === null || $d['ngay_ket_thuc'] > $ngay)) return true;
    return false;
};
// Lần đăng ký gần nhất, chuỗi dấu ? cho truy vấn IN, định dạng điểm 1 chữ số thập phân
$cur = end($dks);
$ph = implode(',', array_fill(0, count($dkIds), '?'));
$fmt = fn($v) => $v === null ? '—' : number_format((float)$v, 1);

/* ---------- Chuyên cần theo buổi ---------- */
$dd = [];
foreach (q_all("SELECT buoi_hoc_id, trang_thai, ghi_chu FROM diem_danh WHERE dang_ky_id IN ($ph)", $dkIds) as $r) $dd[$r['buoi_hoc_id']] = $r;
// Các buổi của lớp; tuần 1 tính từ thứ Hai của tuần khai giảng
$sessions = q_all("SELECT id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, trang_thai, diem_danh_chot FROM buoi_hoc
                   WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy' ORDER BY ngay, gio_bat_dau, id", [$lop['id']]);
$mon0 = strtotime('monday this week', strtotime($lop['ngay_bat_dau'] ?: ($sessions[0]['ngay'] ?? 'today')));
$count = ['co_mat' => 0, 'di_muon' => 0, 'vang_co_phep' => 0, 'vang_khong_phep' => 0];
$attRows = []; $lastWeek = null; $upcoming = 0;
// Mỗi buổi đã bắt đầu: trạng thái điểm danh (chỉ đếm buổi đã chốt); buổi chưa tới chỉ đếm số buổi sắp tới
foreach ($sessions as $i => $b) {
    $started = strtotime($b['ngay'] . ' ' . $b['gio_bat_dau']) <= time();
    if (!$started) { if ($inClass($b['ngay'])) $upcoming++; continue; }
    $week = intdiv((int)round((strtotime('monday this week', strtotime($b['ngay'])) - $mon0) / 86400), 7) + 1;
    $a = $dd[$b['id']] ?? null;
    if ($a) {
        $state = status_tag('dd', $a['trang_thai']) . (!$b['diem_danh_chot'] ? ' <span class="note">nháp</span>' : '');
        if ($b['diem_danh_chot']) $count[$a['trang_thai']]++;
    } elseif (!$inClass($b['ngay'])) {
        $state = '<span class="note">' . ($b['ngay'] < $dks[0]['ngay_hieu_luc'] ? 'Chưa vào lớp' : 'Không học (đã rời lớp)') . '</span>';
    } else {
        $state = '<span class="note">' . ($b['diem_danh_chot'] ? 'Không được điểm danh' : 'Chưa điểm danh') . '</span>';
    }
    $attRows[] = [
        $week !== $lastWeek ? '<b>Tuần ' . $week . '</b>' : '',
        'Buổi ' . ($i + 1), e(thu_ngay($b['ngay'])),
        '<div class="td-wrap">' . e($b['noi_dung'] ?? '') . '</div>', $state, e($a['ghi_chu'] ?? ''),
    ];
    $lastWeek = $week;
}
// Tỷ lệ chuyên cần = (có mặt + đi muộn) / số buổi đã chốt
$recorded = array_sum($count);
$attendPct = $recorded ? round(($count['co_mat'] + $count['di_muon']) * 100 / $recorded) : null;

/* ---------- Bài tập ---------- */
$hw = q_all("SELECT bt.id, bt.tieu_de, bt.han_nop, bt.created_at, n.id nop_id, n.nop_luc, n.ten_tep_goc, n.kich_thuoc, n.diem, n.nhan_xet
             FROM bai_tap bt LEFT JOIN bai_nop n ON n.bai_tap_id = bt.id AND n.hoc_sinh_id = ?
             WHERE bt.lop_hoc_id = ? ORDER BY bt.han_nop", [$hs['id'], $lop['id']]);
// Cùng quy tắc với homework_due_sql(): phải làm khi có trong lớp vào ngày hạn nộp, hoặc đã nộp
$hw = array_values(array_filter($hw, fn($h) => $h['nop_id'] || $inClass(substr($h['han_nop'], 0, 10))));
// Mỗi bài tập: đếm bài phải nộp, đã nộp, nộp muộn, điểm; tình trạng và tệp bài làm
$due = 0; $done = 0; $late = 0; $grades = [];
$hwRows = array_map(function ($h) use (&$due, &$done, &$late, &$grades, $fmt) {
    $past = strtotime($h['han_nop']) < time();
    if ($past || $h['nop_id']) $due++;
    if ($h['nop_id']) {
        $done++;
        $isLate = strtotime($h['nop_luc']) > strtotime($h['han_nop']);
        if ($isLate) $late++;
        if ($h['diem'] !== null) $grades[] = (float)$h['diem'];
        $state = $h['diem'] !== null ? tag('Đã chấm', 'g') : tag('Chờ chấm');
        $state .= $isLate ? ' ' . tag('Nộp muộn', 'r') : '';
        $file = submission_row((int)$h['nop_id'], $h['ten_tep_goc'], (int)$h['kich_thuoc'], ' · ' . fmt_date($h['nop_luc'], 'H:i d/m'));
    } else {
        $state = $past ? tag('Thiếu bài', 'r') : tag('Chưa đến hạn', 'y');
        $file = '—';
    }
    return [e($h['tieu_de']), e(fmt_date($h['han_nop'], 'H:i d/m')), $state, $file,
        '<b>' . $fmt($h['diem']) . '</b>', '<div class="td-wrap">' . e($h['nhan_xet'] ?? '') . '</div>'];
}, $hw);

/* ---------- Kiểm tra ---------- */
$tests = q_all("SELECT t.ten, t.ngay, t.trang_thai, k.nghe, k.noi, k.doc, k.viet, k.trung_binh, k.nhan_xet
                FROM ket_qua k JOIN dot_kiem_tra t ON t.id = k.dot_kiem_tra_id
                WHERE k.dang_ky_id IN ($ph) ORDER BY COALESCE(t.ngay, t.created_at), t.id", $dkIds);
// Đợt gần nhất đã có điểm trung bình
$lastTest = null;
foreach ($tests as $t) if ($t['trung_binh'] !== null) $lastTest = $t;

// Hiển thị: liên kết quay lại, các ô tổng hợp, bảng kết quả kiểm tra, bài tập, chuyên cần
render_header('Quá trình học · ' . $hs['ho_ten'], 'giaovien/diem.php');
echo '<p><a href="' . e(url('giaovien/diem.php?lop=' . $lop['id'])) . '">← Kết quả học tập lớp ' . e($lop['ma']) . '</a></p>';
echo page_head($hs['ho_ten'] . ' · ' . $hs['ma']);

echo stats([
    [$attendPct === null ? '—' : $attendPct . '%', "Chuyên cần · có mặt " . ($count['co_mat'] + $count['di_muon']) . "/$recorded buổi" . ($count['di_muon'] ? " ({$count['di_muon']} đi muộn)" : '')],
    [(string)($count['vang_co_phep'] + $count['vang_khong_phep']), "Buổi vắng · {$count['vang_khong_phep']} không phép"],
    ["$done/$due", 'Bài tập đã nộp' . ($late ? " · $late nộp muộn" : '')],
    [$grades ? number_format(array_sum($grades) / count($grades), 1) : '—', 'Điểm TB bài tập (thang 10)'],
    [$lastTest ? number_format((float)$lastTest['trung_binh'], 1) : '—', $lastTest ? 'Band TB · ' . $lastTest['ten'] : 'Chưa có điểm kiểm tra'],
]);

echo panel('Kết quả kiểm tra', table(['Đợt', 'Ngày', 'Nghe', 'Nói', 'Đọc', 'Viết', 'Trung bình', 'Nhận xét'], array_map(fn($t) => [
    e($t['ten']) . ($t['trang_thai'] !== 'cong_bo' ? ' <span class="note">nháp</span>' : ''), e($t['ngay'] ? fmt_date($t['ngay']) : '—'),
    $fmt($t['nghe']), $fmt($t['noi']), $fmt($t['doc']), $fmt($t['viet']), '<b>' . $fmt($t['trung_binh']) . '</b>',
    '<div class="td-wrap">' . e($t['nhan_xet'] ?? '') . '</div>',
], $tests), 'Chưa có điểm kiểm tra.'));

echo panel('Bài tập', table(['Bài tập', 'Hạn nộp', 'Trạng thái', 'Bài làm', 'Điểm', 'Nhận xét'], $hwRows, 'Lớp chưa giao bài tập nào.'));

echo panel('Chuyên cần theo buổi', table(['Tuần', 'Buổi', 'Ngày', 'Nội dung', 'Điểm danh', 'Ghi chú'], $attRows, 'Lớp chưa học buổi nào.')
    . ($upcoming ? '<p class="note" style="margin-top:10px">Còn ' . $upcoming . ' buổi sắp tới.</p>' : ''));
render_footer();
