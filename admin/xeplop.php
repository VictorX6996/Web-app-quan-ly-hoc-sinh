<?php
// Xếp lớp & báo nghỉ: thêm từng học sinh vào lớp, chuyển lớp, duyệt/từ chối báo nghỉ của giáo viên.
// Học sinh không gửi đề nghị trên web: chuyển lớp / ngừng học / bảo lưu do quản trị viên làm trực tiếp (trao đổi tại trung tâm).
// Đề nghị chuyển lớp / ngừng học cũ trong dữ liệu chỉ còn để xem lịch sử; nếu còn chờ thì chỉ từ chối được.
// (chuyển lớp, ngừng học của học sinh; báo nghỉ của giáo viên -> duyệt thì hủy buổi, giáo viên xếp buổi bù ở trang Lịch dạy).
// Giáo viên không gửi đề nghị đổi buổi; lớp chưa khai giảng cần đổi lịch thì quản trị viên đổi ở trang Lớp học.
// Trung tâm không dùng dạy thay: mỗi lớp chỉ do giáo viên phụ trách dạy.
require dirname(__DIR__) . '/includes/bootstrap.php';
// Chỉ quản trị viên được vào
$u = require_role('admin');

// Lỗi riêng của từng form và giá trị mặc định (có thể chọn sẵn lớp / đăng ký qua đường dẫn)
$errors = ['add' => null, 'move' => null];
$old = ['hs' => null, 'lop' => get_int('lop'), 'dk' => get_int('dk'), 'lop_moi' => null, 'ngay' => date('Y-m-d'), 'ngay_chuyen' => date('Y-m-d')];

// Xử lý các thao tác gửi lên
if (is_post()) {
    csrf_check();
    $action = post_str('action');

    /* ---------- Thêm một học sinh vào lớp ---------- */
    if ($action === 'add') {
        $old = array_merge($old, ['hs' => post_int('hs'), 'lop' => post_int('lop'), 'ngay' => post_str('ngay', 10)]);
        if (!$old['hs'] || !$old['lop']) $errors['add'] = 'Chọn học sinh và lớp.';
        else {
            try {
                // Xếp học sinh vào lớp (kiểm tra đủ điều kiện trong enroll), ghi nhật ký
                tx(fn() => enroll($old['hs'], $old['lop'], $old['ngay'], (int)$u['id']));
                $hs = q_one('SELECT ma, ho_ten FROM hoc_sinh WHERE id = ?', [$old['hs']]);
                $ma = q_val('SELECT ma FROM lop_hoc WHERE id = ?', [$old['lop']]);
                write_log('Thêm học sinh vào lớp', $ma, "{$hs['ma']} – {$hs['ho_ten']}");
                flash('ok', "Đã thêm {$hs['ho_ten']} vào lớp $ma.");
                redirect('admin/xeplop.php?lop=' . $old['lop']);
            } catch (DomainException $e) {
                $errors['add'] = $e->getMessage();
            }
        }
    }

    /* ---------- Chuyển lớp ---------- */
    if ($action === 'move') {
        $old = array_merge($old, ['dk' => post_int('dk'), 'lop_moi' => post_int('lop_moi'), 'ngay_chuyen' => post_str('ngay_chuyen', 10)]);
        if (!$old['dk'] || !$old['lop_moi']) $errors['move'] = 'Chọn học sinh (theo lớp hiện tại) và lớp mới.';
        else {
            try {
                // Chuyển lớp: kết thúc đăng ký cũ và tạo đăng ký ở lớp mới (transfer), ghi nhật ký
                $dk = q_one('SELECT h.ma, h.ho_ten, l.ma ma_lop FROM dang_ky d JOIN hoc_sinh h ON h.id = d.hoc_sinh_id JOIN lop_hoc l ON l.id = d.lop_hoc_id WHERE d.id = ?', [$old['dk']]);
                transfer($old['dk'], $old['lop_moi'], $old['ngay_chuyen'], (int)$u['id']);
                $to = q_val('SELECT ma FROM lop_hoc WHERE id = ?', [$old['lop_moi']]);
                write_log('Chuyển lớp', $dk['ma'], "{$dk['ma_lop']} → $to");
                flash('ok', "Đã chuyển {$dk['ho_ten']} từ {$dk['ma_lop']} sang $to. Lịch sử ở lớp cũ được giữ.");
                redirect('admin/xeplop.php');
            } catch (DomainException $e) {
                $errors['move'] = $e->getMessage();
            }
        }
    }

    /* ---------- Xử lý đề nghị ---------- */
    if (in_array($action, ['approve', 'reject'], true) && ($id = post_int('id'))) {
        $dn = q_one("SELECT n.*, t.ten_dang_nhap, t.ho_ten ten_nguoi_gui, t.hoc_sinh_id, t.giao_vien_id
                     FROM de_nghi n JOIN tai_khoan t ON t.id = n.tai_khoan_id WHERE n.id = ?", [$id]);
        // Đề nghị phải còn ở trạng thái chờ xử lý
        $reply = post_str('phan_hoi', 500);
        if (!$dn || $dn['trang_thai'] !== 'cho_xu_ly') {
            flash('err', 'Đề nghị không còn ở trạng thái chờ xử lý.');
            redirect('admin/xeplop.php');
        }
        $loai = label('dn_loai', $dn['loai']);
        // Đóng đề nghị: lưu kết quả, người xử lý, thời điểm và phản hồi
        $close = function (string $status, ?string $note = null) use ($id, $u, $reply) {
            q('UPDATE de_nghi SET trang_thai = ?, nguoi_xu_ly_id = ?, xu_ly_luc = NOW(), phan_hoi = ? WHERE id = ?',
                [$status, $u['id'], trim($reply . ($note ? ($reply ? ' · ' : '') . $note : '')) ?: null, $id]);
        };

        // Từ chối: bắt buộc nhập lý do
        if ($action === 'reject') {
            if ($reply === '') {
                flash('err', 'Nhập lý do khi từ chối đề nghị để người gửi biết.');
            } else {
                $close('tu_choi');
                write_log('Từ chối đề nghị', $dn['ten_dang_nhap'], "$loai: $reply");
                flash('ok', "Đã từ chối đề nghị $loai của {$dn['ten_nguoi_gui']}.");
            }
            redirect('admin/xeplop.php');
        }

        try {
            if ($dn['loai'] !== 'bao_nghi') {
                throw new DomainException('Loại đề nghị này không còn được hỗ trợ; hãy từ chối.');
            } else { // bao_nghi
                $buoi = q_one('SELECT b.*, l.ma ma_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id = b.lop_hoc_id WHERE b.id = ?', [$dn['buoi_hoc_id']]);
                // Chỉ báo nghỉ buổi chưa tới giờ vào ca (buổi đã bắt đầu là đã dạy / đang dạy)
                if (!$buoi || $buoi['trang_thai'] !== 'da_len_lich' || $buoi['ngay'] . ' ' . fmt_time($buoi['gio_bat_dau']) <= date('Y-m-d H:i')) {
                    throw new DomainException('Buổi học đã tới giờ vào ca hoặc đã bị hủy, không thể duyệt báo nghỉ.');
                }
                // Duyệt báo nghỉ = hủy buổi; giáo viên xếp buổi bù ở trang Lịch dạy
                tx(function () use ($buoi, $close) {
                    q("UPDATE buoi_hoc SET trang_thai = 'da_huy', ly_do_doi = 'Giáo viên báo nghỉ' WHERE id = ?", [$buoi['id']]);
                    q('DELETE FROM diem_danh WHERE buoi_hoc_id = ?', [$buoi['id']]);   // phòng trường hợp có bản nháp
                    $close('da_duyet', 'Đã hủy buổi học, giáo viên xếp buổi bù');
                });
                $note = "hủy buổi {$buoi['ma_lop']} " . session_text($buoi);
            }
            write_log('Duyệt đề nghị', $dn['ten_dang_nhap'], $loai . ($note ? ": $note" : ''));
            flash('ok', "Đã duyệt đề nghị $loai của {$dn['ten_nguoi_gui']}.");
        } catch (DomainException $e) {
            flash('err', "Chưa duyệt được đề nghị $loai của {$dn['ten_nguoi_gui']}: " . $e->getMessage());
        }
        redirect('admin/xeplop.php');
    }
}

/* ---------- Dữ liệu cho form ---------- */
// Chỉ học sinh chưa có lớp đang học (mỗi học sinh chỉ học một khóa tại một thời điểm; đổi lớp thì dùng Chuyển lớp).
// Học sinh bảo lưu hiện kèm số buổi còn lại để xếp vào lớp cùng khóa.
// Danh sách chọn học sinh
$students = q_all("SELECT h.id, h.ma, h.ho_ten, h.trang_thai,
                          (SELECT CONCAT(l.ma, ' – ', d.ghi_chu) FROM dang_ky d JOIN lop_hoc l ON l.id = d.lop_hoc_id
                           WHERE d.hoc_sinh_id = h.id AND d.trang_thai = 'bao_luu' ORDER BY d.id DESC LIMIT 1) bao_luu
                   FROM hoc_sinh h WHERE h.trang_thai IN ('dang_hoc','bao_luu')
                     AND NOT EXISTS (SELECT 1 FROM dang_ky d WHERE d.hoc_sinh_id = h.id AND d.trang_thai = 'hieu_luc') ORDER BY h.trang_thai, h.ma");
$hsOptions = [];
foreach ($students as $s) $hsOptions[$s['id']] = "{$s['ma']} · {$s['ho_ten']}" . ($s['trang_thai'] === 'bao_luu' ? ' (bảo lưu' . ($s['bao_luu'] ? ': ' . $s['bao_luu'] : '') . ')' : '');

// Danh sách chọn cho form Chuyển lớp: các đăng ký đang hiệu lực, và các lớp còn mở
$enrollments = q_all("SELECT d.id, h.ma, h.ho_ten, l.ma ma_lop, l.ten ten_lop FROM dang_ky d
                      JOIN hoc_sinh h ON h.id = d.hoc_sinh_id JOIN lop_hoc l ON l.id = d.lop_hoc_id
                      WHERE d.trang_thai = 'hieu_luc' ORDER BY h.ma, l.ma");
$dkOptions = [];
foreach ($enrollments as $d) $dkOptions[$d['id']] = "{$d['ma']} · {$d['ho_ten']} — {$d['ma_lop']} {$d['ten_lop']}";
$classOptions = open_class_options();

// Đề nghị đang chờ và 20 đề nghị đã xử lý gần nhất
$pending = q_all("SELECT n.*, t.ho_ten ten_nguoi_gui, t.vai_tro,
                         hs.ma ma_hs, lc.ma lop_cu, ld.ma lop_dich, ld.ten ten_lop_dich,
                         b.ngay, b.gio_bat_dau, b.gio_ket_thuc, lb.ma lop_buoi, pm.ten phong_moi_ten
                  FROM de_nghi n JOIN tai_khoan t ON t.id = n.tai_khoan_id
                  LEFT JOIN dang_ky d ON d.id = n.dang_ky_id LEFT JOIN hoc_sinh hs ON hs.id = d.hoc_sinh_id
                  LEFT JOIN lop_hoc lc ON lc.id = d.lop_hoc_id LEFT JOIN lop_hoc ld ON ld.id = n.lop_dich_id
                  LEFT JOIN buoi_hoc b ON b.id = n.buoi_hoc_id LEFT JOIN lop_hoc lb ON lb.id = b.lop_hoc_id
                  LEFT JOIN phong_hoc pm ON pm.id = n.phong_moi
                  WHERE n.trang_thai = 'cho_xu_ly' ORDER BY n.created_at");
$done = q_all("SELECT n.*, t.ho_ten ten_nguoi_gui, x.ten_dang_nhap nguoi_xu_ly FROM de_nghi n
               JOIN tai_khoan t ON t.id = n.tai_khoan_id LEFT JOIN tai_khoan x ON x.id = n.nguoi_xu_ly_id
               WHERE n.trang_thai <> 'cho_xu_ly' ORDER BY n.xu_ly_luc DESC LIMIT 20");

// Kiểu form một cột dùng chung
$inline = 'class="form" style="border:0;padding:0;grid-template-columns:1fr" novalidate';

// Hiển thị trang: hai form Thêm học sinh vào lớp và Chuyển lớp
render_header('Xếp lớp & báo nghỉ', 'admin/xeplop.php');
echo page_head('Xếp lớp & báo nghỉ');

echo '<div class="cols">';
echo panel('Thêm học sinh vào lớp', errors_html(array_filter([$errors['add']]))
    . '<form method="post" ' . $inline . '>' . csrf_field() . '<input type="hidden" name="action" value="add">'
    . select_field('hs', 'Học sinh', $hsOptions, $old['hs'], ['placeholder' => '— Chọn học sinh —'])
    . select_field('lop', 'Lớp', $classOptions, $old['lop'], ['placeholder' => '— Chọn lớp —'])
    . input_field('ngay', 'Ngày hiệu lực', $old['ngay'], ['type' => 'date', 'attrs' => ' min="' . date('Y-m-d') . '"'])
    . '<div><button class="btn" type="submit">Thêm vào lớp</button></div>'
    . '</form>');
echo panel('Chuyển lớp', errors_html(array_filter([$errors['move']]))
    . '<form method="post" ' . $inline . '>' . csrf_field() . '<input type="hidden" name="action" value="move">'
    . select_field('dk', 'Học sinh – lớp hiện tại', $dkOptions, $old['dk'], ['placeholder' => '— Chọn học sinh —'])
    . select_field('lop_moi', 'Chuyển sang lớp', $classOptions, $old['lop_moi'], ['placeholder' => '— Chọn lớp mới —'])
    . input_field('ngay_chuyen', 'Ngày chuyển', $old['ngay_chuyen'], ['type' => 'date', 'attrs' => ' min="' . date('Y-m-d') . '"'])
    . '<div><button class="btn" type="submit">Chuyển lớp</button></div>'
    . '</form>');
echo '</div>';

/* ---------- Đề nghị chờ xử lý ---------- */
$rows = [];
foreach ($pending as $n) {
    // Mỗi đề nghị: người gửi, nội dung theo loại, ô phản hồi và nút Duyệt / Từ chối
    $who = e($n['ten_nguoi_gui']) . ' <span class="note">(' . ($n['vai_tro'] === 'giaovien' ? 'GV' : 'HS') . ')</span>';
    $detail = match ($n['loai']) {
        'chuyen_lop' => e("{$n['lop_cu']} → {$n['lop_dich']}"),
        'ngung_hoc'  => e("Lớp {$n['lop_cu']}"),
        'bao_nghi'   => e("{$n['lop_buoi']} · " . ($n['ngay'] ? session_text($n) : '')),
        'doi_buoi'   => e("{$n['lop_buoi']} · " . ($n['ngay'] ? session_text($n) : '') . ' → ' . thu_ngay($n['ngay_moi']) . ' '
                          . (isset(CA_HOC[(int)$n['ca_moi']]) ? ca_label((int)$n['ca_moi']) : '') . ' · ' . $n['phong_moi_ten']),
        default      => '',
    };
    if ($n['noi_dung']) $detail .= '<br><span class="note">' . e($n['noi_dung']) . '</span>';

    $f = '<form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">' . csrf_field()
        . '<input type="hidden" name="id" value="' . e($n['id']) . '">';
    $f .= '<input name="phan_hoi" placeholder="Phản hồi (bắt buộc khi từ chối)" aria-label="Phản hồi" style="width:auto;min-width:265px">'
        . '<button class="btn sm" name="action" value="approve"' . ($n['loai'] === 'bao_nghi' ? ' onclick="return confirm(\'Duyệt báo nghỉ sẽ hủy buổi học này. Tiếp tục?\')">Duyệt (hủy buổi)' : '>Duyệt') . '</button>'
        . '<button class="btn sm ghost" name="action" value="reject">Từ chối</button></form>';
    $rows[] = [$who, e(label('dn_loai', $n['loai'])), $detail, e(fmt_date($n['created_at'], 'd/m H:i')), $f];
}
echo panel('Báo nghỉ chờ duyệt', table(['Người gửi', 'Loại', 'Chi tiết', 'Ngày gửi', 'Xử lý'], $rows, 'Không có báo nghỉ nào đang chờ.'));

// Bảng đề nghị đã xử lý
echo panel('Đề nghị đã xử lý gần đây', table(['Người gửi', 'Loại', 'Kết quả', 'Phản hồi', 'Người xử lý', 'Lúc'], array_map(fn($n) => [
    e($n['ten_nguoi_gui']), e(label('dn_loai', $n['loai'])), status_tag('dn', $n['trang_thai']), e($n['phan_hoi'] ?? '—'),
    e($n['nguoi_xu_ly'] ?? '—'), e(fmt_date($n['xu_ly_luc'], 'd/m H:i')),
], $done), 'Chưa có đề nghị nào được xử lý.'));

render_footer();
