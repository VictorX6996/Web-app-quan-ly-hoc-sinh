<?php
// Lịch dạy của giáo viên: lịch tuần, lớp phụ trách, báo nghỉ buổi sắp tới và xếp buổi bù.
// Báo nghỉ -> quản trị viên duyệt thì buổi bị hủy -> lớp thiếu buổi -> giáo viên xếp buổi bù ở đây
// (tổng số buổi không vượt số buổi của khóa học; kiểm tra trùng lớp, phòng, giáo viên, học sinh, ngày nghỉ lễ).
// Giáo viên không tự đổi lịch: lớp chưa khai giảng cần đổi lịch thì quản trị viên đổi ở trang Lớp học.
require dirname(__DIR__) . '/includes/bootstrap.php';
// Chỉ giáo viên được vào
$u = require_role('giaovien');
$gv = (int)$u['giao_vien_id'];

/** Số buổi còn thiếu so với khóa học (buổi đã hủy chưa xếp bù). */
function owed_count(array $lop): int
{
    $soBuoi = (int)q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$lop['khoa_hoc_id']]);
    return max(0, $soBuoi - (int)q_val("SELECT COUNT(*) FROM buoi_hoc WHERE lop_hoc_id = ? AND trang_thai <> 'da_huy'", [$lop['id']]));
}

// Xếp buổi bù: ?bu=<lớp> mở form; chỉ với lớp mình phụ trách đang thiếu buổi
$buLop = ($bu = get_int('bu') ?? post_int('bu')) ? my_class($bu, $gv) : null;
$buErr = [];
// Giá trị mặc định của form buổi bù: ngày mai, ca cố định của lớp
$buOld = ['ngay' => date('Y-m-d', strtotime('+1 day')), 'ca' => $buLop['ca_hoc'] ?? null, 'phong' => null, 'noi_dung' => ''];
// Xếp buổi bù: kiểm tra lớp còn thiếu buổi, ngày, ca, phòng
if (is_post() && post_str('action') === 'hoc_bu') {
    csrf_check();
    if (!$buLop) { flash('err', 'Lớp không thuộc phạm vi bạn phụ trách.'); redirect('giaovien/index.php'); }
    $buOld = ['ngay' => post_str('ngay', 10), 'ca' => post_int('ca'), 'phong' => post_int('phong'), 'noi_dung' => post_str('noi_dung', 255)];
    [$s, $e] = CA_HOC[$buOld['ca'] ?? 0] ?? ['', ''];
    if (!owed_count($buLop)) $buErr[] = "Lớp {$buLop['ma']} đã đủ số buổi của khóa học, không cần xếp bù.";
    if (!valid_date($buOld['ngay']) || $buOld['ngay'] < date('Y-m-d')) $buErr[] = 'Chọn ngày học bù từ hôm nay trở đi.';
    if ($s === '') $buErr[] = 'Chọn ca học.';
    if (!$buOld['phong']) $buErr[] = 'Chọn phòng học.';
    elseif ($s !== '' && $buOld['ngay'] === date('Y-m-d') && $s <= date('H:i')) $buErr[] = 'Ca này hôm nay đã qua giờ vào ca.';
    if (!$buErr) {
        // Buổi bù được xếp cả sau ngày kết thúc dự kiến (ngày kết thúc của lớp lùi theo)
        $buErr = check_session(['ngay_ket_thuc' => null] + $buLop, $gv, $buOld['phong'], $buOld['ngay'], $s, $e, null, max(1, class_size((int)$buLop['id'])));
    }
    if (!$buErr) {
        // Thêm buổi bù, lùi ngày kết thúc của lớp nếu cần, cập nhật trạng thái lớp
        tx(function () use ($buLop, $gv, $buOld, $s, $e, $u) {
            q('INSERT INTO buoi_hoc (lop_hoc_id, giao_vien_id, phong_hoc_id, ngay, gio_bat_dau, gio_ket_thuc, noi_dung, created_by) VALUES (?,?,?,?,?,?,?,?)',
                [$buLop['id'], $gv, $buOld['phong'], $buOld['ngay'], $s, $e, $buOld['noi_dung'] ?: null, $u['id']]);
            q("UPDATE lop_hoc SET ngay_ket_thuc = GREATEST(COALESCE(ngay_ket_thuc, ?), ?) WHERE id = ?", [$buOld['ngay'], $buOld['ngay'], $buLop['id']]);
            refresh_class_status((int)$buLop['id']);
        });
        write_log('Thêm buổi học bù', $buLop['ma'], fmt_date($buOld['ngay']) . " · {$s}–{$e}" . ($buOld['noi_dung'] ? ' · ' . $buOld['noi_dung'] : ''));
        // Lớp còn thiếu buổi thì mở lại form để xếp tiếp
        $left = owed_count($buLop);
        flash('ok', "Đã xếp buổi bù cho lớp {$buLop['ma']} vào " . thu_ngay($buOld['ngay']) . " {$s}–{$e}." . ($left ? " Lớp còn thiếu $left buổi." : ' Lớp đã đủ số buổi.'));
        redirect('giaovien/index.php?tuan=' . $buOld['ngay'] . ($left ? '&bu=' . $buLop['id'] . '#bu' : ''));
    }
}

// Báo nghỉ một buổi sắp tới -> đề nghị gửi quản trị viên (duyệt thì buổi bị hủy, giáo viên xếp buổi bù)
if (is_post() && post_str('action') === 'bao_nghi') {
    csrf_check();
    // Buổi phải do mình dạy, chưa tới giờ vào ca; cần lý do và chưa có báo nghỉ đang chờ
    $b = q_one("SELECT b.*, l.ma ma_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id
                WHERE b.id = ? AND b.giao_vien_id = ? AND b.trang_thai = 'da_len_lich' AND TIMESTAMP(b.ngay, b.gio_bat_dau) > NOW()
                      AND NOT " . overdue_sql(), [post_int('buoi'), $gv]);
    $reason = post_str('ly_do', 500);
    if (!$b) flash('err', 'Chỉ báo nghỉ được buổi chưa tới giờ vào ca do bạn dạy.');
    elseif ($reason === '') flash('err', 'Nhập lý do báo nghỉ.');
    elseif (q_val("SELECT 1 FROM de_nghi WHERE buoi_hoc_id = ? AND loai = 'bao_nghi' AND trang_thai = 'cho_xu_ly'", [$b['id']])) flash('info', 'Buổi này đã có đề nghị đang chờ xử lý.');
    else {
        q("INSERT INTO de_nghi (tai_khoan_id, loai, buoi_hoc_id, noi_dung) VALUES (?, 'bao_nghi', ?, ?)", [$u['id'], $b['id'], $reason]);
        write_log('Gửi báo nghỉ', $b['ma_lop'], session_text($b) . " · $reason");
        flash('ok', 'Đã gửi báo nghỉ buổi ' . session_text($b) . '. Khi quản trị viên duyệt, buổi sẽ bị hủy; lớp hiện "Thiếu buổi" trong bảng Lớp của tôi để bạn xếp buổi bù.');
    }
    redirect('giaovien/index.php');
}

// Chọn tuần: ?tuan=YYYY-MM-DD (bất kỳ ngày nào trong tuần)
$tuan = $_GET['tuan'] ?? '';
$mon = week_monday(preg_match('/^\d{4}-\d{2}-\d{2}$/', $tuan) ? $tuan : null);
$sat = date('Y-m-d', strtotime("$mon +6 day"));

// Buổi dạy trong tuần của các lớp mình phụ trách
$buoi = q_all(
    "SELECT b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ten ten_lop, p.ten ten_phong
     FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
     WHERE b.giao_vien_id = ? AND b.ngay BETWEEN ? AND ? AND b.trang_thai <> 'da_huy' AND NOT " . overdue_sql() . "
     ORDER BY b.ngay, b.gio_bat_dau", [$gv, $mon, $sat]);

$lop = q_all(
    "SELECT l.id, l.ma, l.ten, l.si_so_toi_da, l.trang_thai, l.ngay_bat_dau, k.so_buoi,
            (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy') so_buoi_co,
            (SELECT COUNT(*) FROM buoi_hoc b WHERE b.lop_hoc_id = l.id AND b.trang_thai <> 'da_huy' AND b.diem_danh_chot = 0
                    AND " . deadline_sql() . " < NOW()) tre_chot,
            (SELECT COUNT(*) FROM dang_ky d WHERE d.lop_hoc_id = l.id AND d.trang_thai = 'hieu_luc') si_so
     FROM lop_hoc l JOIN khoa_hoc k ON k.id = l.khoa_hoc_id
     WHERE l.giao_vien_id = ? AND l.trang_thai IN ('cho_lich','dang_hoc')
     ORDER BY l.ma", [$gv]);

$soHs = q_val(
    "SELECT COUNT(DISTINCT d.hoc_sinh_id) FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
     WHERE l.giao_vien_id = ? AND d.trang_thai = 'hieu_luc' AND l.trang_thai IN ('cho_lich','dang_hoc')", [$gv]);

// Nút chuyển tuần trước / tuần này / tuần sau
$prev = date('Y-m-d', strtotime("$mon -7 day"));
$next = date('Y-m-d', strtotime("$mon +7 day"));
$nav = '<div class="tools"><a class="btn sm ghost" href="?tuan=' . $prev . '">← Tuần trước</a>'
     . '<a class="btn sm ghost" href="?">Tuần này</a>'
     . '<a class="btn sm ghost" href="?tuan=' . $next . '">Tuần sau →</a></div>';

// Hiển thị trang: các ô tổng hợp
render_header('Lịch dạy', 'giaovien/index.php');
echo page_head('Lịch dạy');
echo stats([[count($lop), 'Lớp phụ trách'], [count($buoi), 'Buổi tuần này'], [$soHs, 'Học sinh']]);

// Form xếp buổi bù (mở từ nút "Xếp buổi bù" trong bảng Lớp của tôi)
if ($buLop && ($owed = owed_count($buLop))) {
    echo '<div id="bu">' . panel("Xếp buổi bù · lớp {$buLop['ma']} – {$buLop['ten']} · thiếu $owed buổi", errors_html($buErr)
        . '<p class="note" style="margin-top:0">Lịch cố định: ' . e(thu_text($buLop['thu_hoc']) . ' · ' . ca_label((int)$buLop['ca_hoc']))
        . '</p>'
        . '<form method="post" class="form" novalidate>' . csrf_field()
        . '<input type="hidden" name="action" value="hoc_bu"><input type="hidden" name="bu" value="' . e($buLop['id']) . '">'
        . input_field('ngay', 'Ngày học bù', $buOld['ngay'], ['type' => 'date', 'required' => true, 'attrs' => ' min="' . date('Y-m-d') . '"'])
        . select_field('ca', 'Ca học', ca_options(), $buOld['ca'], ['placeholder' => '— Chọn ca —'])
        . select_field('phong', 'Phòng', room_options(), $buOld['phong'] ?? $buLop['phong_hoc_id'] ?? null, ['placeholder' => '— Chọn phòng —'])
        . input_field('noi_dung', 'Nội dung buổi học', $buOld['noi_dung'])
        . '<div class="full"><button class="btn" type="submit">Xếp buổi bù</button> <a class="btn ghost" href="?">Hủy</a></div></form>') . '</div>';
} elseif ($buLop) {
    echo '<div id="bu" class="alert info">Lớp ' . e($buLop['ma']) . ' không cần học bù: lớp đã đủ ' . e(q_val('SELECT so_buoi FROM khoa_hoc WHERE id = ?', [$buLop['khoa_hoc_id']]))
        . ' buổi của khóa học.</div>';
}

// Lịch tuần và bảng Lớp của tôi (số buổi còn thiếu, nút Xếp buổi bù, buổi quá hạn chốt điểm danh)
echo panel('Tuần ' . date('d/m', strtotime($mon)) . ' – ' . date('d/m', strtotime($sat)), $nav . week_grid($buoi, $mon));
echo panel('Lớp của tôi', table(['Mã', 'Lớp', 'Sĩ số', 'Số buổi', 'Trạng thái'], array_map(fn($l) => [
    e($l['ma']), e($l['ten']),
    e($l['si_so'] . '/' . $l['si_so_toi_da']),
    e($l['so_buoi_co'] . '/' . $l['so_buoi'])
        . ($l['so_buoi_co'] < $l['so_buoi'] ? ' ' . tag('Thiếu ' . ($l['so_buoi'] - $l['so_buoi_co']) . ' buổi', 'r') : '')
        . ' <a class="btn sm' . ($l['so_buoi_co'] < $l['so_buoi'] ? '' : ' ghost') . '" href="?bu=' . e($l['id']) . '#bu">Xếp buổi bù</a>'
        . ($l['tre_chot'] ? ' ' . tag($l['tre_chot'] . ' buổi quá hạn chốt điểm danh', 'r') : ''),
    status_tag('lop', $l['trang_thai'])
        . ($l['trang_thai'] === 'cho_lich' && $l['ngay_bat_dau'] && $l['ngay_bat_dau'] < date('Y-m-d') ? ' ' . tag('Quá ngày khai giảng, chờ dời lịch', 'r') : ''),
], $lop), 'Bạn chưa được phân công lớp nào.'));

// Buổi sắp tới (14 ngày) kèm báo nghỉ
$next = q_all("SELECT b.*, l.ma ma_lop, l.ten ten_lop, p.ten ten_phong,
                      (SELECT trang_thai FROM de_nghi n WHERE n.buoi_hoc_id = b.id AND n.loai = 'bao_nghi' ORDER BY n.id DESC LIMIT 1) bao_nghi
               FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id JOIN phong_hoc p ON p.id = b.phong_hoc_id
               WHERE b.giao_vien_id = ? AND b.trang_thai = 'da_len_lich' AND TIMESTAMP(b.ngay, b.gio_bat_dau) > NOW()
                     AND b.ngay <= CURDATE() + INTERVAL 14 DAY AND NOT " . overdue_sql() . "
               ORDER BY b.ngay, b.gio_bat_dau", [$gv]);
echo panel('Buổi sắp tới (14 ngày)', table(['Ngày', 'Giờ', 'Lớp', 'Phòng', 'Báo nghỉ'], array_map(fn($b) => [
    e(thu_ngay($b['ngay'])), e(fmt_time($b['gio_bat_dau']) . '–' . fmt_time($b['gio_ket_thuc'])), e($b['ten_lop']), e($b['ten_phong']),
    $b['bao_nghi'] === 'cho_xu_ly' ? status_tag('dn', 'cho_xu_ly')
        : '<form method="post" style="display:inline-flex;gap:4px">' . csrf_field() . '<input type="hidden" name="action" value="bao_nghi">'
          . '<input type="hidden" name="buoi" value="' . e($b['id']) . '"><input name="ly_do" placeholder="Lý do" aria-label="Lý do báo nghỉ" required maxlength="500" style="width:150px;padding:.25rem .5rem">'
          . '<button class="btn sm ghost" type="submit">Báo nghỉ</button></form>'
          . ($b['bao_nghi'] === 'tu_choi' ? ' ' . status_tag('dn', 'tu_choi') : ''),
], $next), 'Không có buổi dạy trong 14 ngày tới.'));

// 10 đề nghị gần nhất của mình (chỉ hiện khi có)
$req = q_all("SELECT n.*, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma ma_lop FROM de_nghi n
              LEFT JOIN buoi_hoc b ON b.id = n.buoi_hoc_id LEFT JOIN lop_hoc l ON l.id = b.lop_hoc_id
              WHERE n.tai_khoan_id = ? ORDER BY n.id DESC LIMIT 10", [$u['id']]);
if ($req) {
    echo panel('Đề nghị của tôi', table(['Gửi lúc', 'Loại', 'Buổi', 'Lý do', 'Trạng thái', 'Phản hồi'], array_map(fn($n) => [
        e(fmt_date($n['created_at'], 'd/m H:i')), e(label('dn_loai', $n['loai'])),
        e($n['ngay'] ? $n['ma_lop'] . ' · ' . session_text($n) : '—'),
        e($n['noi_dung'] ?? ''),
        status_tag('dn', $n['trang_thai']), e($n['phan_hoi'] ?? '—'),
    ], $req)));
}
render_footer();
