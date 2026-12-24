<?php
// Nhập tài khoản học sinh hàng loạt từ Excel (giáo viên vẫn tạo lẻ ở trang Tài khoản): tải tệp mẫu -> điền -> tải lên xem trước (kiểm tra từng dòng) -> tạo -> in phiếu hàng loạt.
// Mỗi dòng hợp lệ tạo hồ sơ + tài khoản như tạo lẻ ở trang Tài khoản (mật khẩu tạm, phải đổi ở lần đăng nhập đầu).
// Dòng lỗi không được tạo; dòng nghi trùng chỉ tạo khi quản trị viên đánh dấu "Vẫn tạo".
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/taikhoan.php';
require_once APP_ROOT . '/includes/upload.php';
require_once APP_ROOT . '/includes/xlsx.php';
// Chỉ quản trị viên được vào
$u = require_role('admin');

// Số dòng tối đa mỗi lần nhập
const IMPORT_MAX_ROWS = 500;
// Cột của từng sheet: khóa => tiêu đề trong tệp mẫu (dấu * = bắt buộc)
const IMPORT_COLS = [
    'hocsinh' => ['ten_dang_nhap' => 'Tên đăng nhập', 'ho_ten' => 'Họ tên *', 'ma' => 'Mã', 'dien_thoai' => 'Điện thoại *', 'email' => 'Email',
                  'ngay_sinh' => 'Ngày sinh *', 'nguoi_lien_he' => 'Người liên hệ', 'sdt_lien_he' => 'Số liên hệ', 'ghi_chu' => 'Ghi chú'],
];
// Tên sheet cần đọc theo vai trò
const IMPORT_SHEETS = ['hocsinh' => 'Học sinh'];

/* ================= TỆP MẪU ================= */
if (get_str('mau')) {
    // Tạo tệp mẫu: sheet "Học sinh" chỉ có dòng tiêu đề + sheet "Hướng dẫn" cách điền từng cột
    $x = new SimpleXlsx();
    foreach (IMPORT_SHEETS as $role => $name) {
        $x->addSheet($name, array_values(IMPORT_COLS[$role]), [], array_fill(0, count(IMPORT_COLS[$role]), 20));
    }
    $x->addSheet('Hướng dẫn', ['Cột', 'Cách điền'], [
        ['Tên đăng nhập', 'Không bắt buộc. 3–50 ký tự: chữ thường không dấu, số, dấu _ hoặc dấu chấm. Để trống: lấy theo mã (vd HS-0412 -> hs0412).'],
        ['Họ tên', 'Bắt buộc.'],
        ['Mã', 'Không bắt buộc. Để trống: hệ thống tự cấp (HS-xxxx).'],
        ['Điện thoại', 'Bắt buộc. 10–11 chữ số, bắt đầu bằng 0 (vd 0912345678).'],
        ['Email', 'Không bắt buộc.'],
        ['Ngày sinh', 'Bắt buộc. Dạng ngày/tháng/năm, vd 25/08/2010.'],
        ['Người liên hệ, Số liên hệ, Ghi chú', 'Không bắt buộc. Vd "Mẹ – Nguyễn Thị A", 0987654321.'],
        ['', 'Mỗi dòng một người, tối đa ' . IMPORT_MAX_ROWS . ' dòng. Không đổi tên sheet và dòng tiêu đề.'],
    ], [32, 100]);
    // Ghi ra tệp tạm, gửi về trình duyệt rồi xóa
    $tmp = tempnam(sys_get_temp_dir(), 'mau');
    $x->save($tmp);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="mau_nhap_tai_khoan.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

/* ================= ĐỌC & KIỂM TRA ================= */

/** Chuẩn hóa tiêu đề cột để so khớp (bỏ dấu *, khoảng trắng thừa, chữ hoa). */
function import_key(string $h): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace('*', '', $h))));
}

/** Ô ngày: số ngày kiểu Excel, dd/mm/yyyy hoặc yyyy-mm-dd -> Y-m-d ('' nếu không đọc được). */
function import_date(string $v): string
{
    if ($v === '') return '';
    // Số ngày kiểu Excel (25569 = ngày 01/01/1970)
    if (preg_match('/^\d+(\.\d+)?$/', $v)) return date('Y-m-d', (int)round(((int)$v - 25569) * 86400));
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $v, $m)) $v = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $v, $m)) $v = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    return valid_date($v) ? $v : '';
}

/** Ô số điện thoại: Excel bỏ số 0 đầu khi ô là số (912345678 -> 0912345678). */
function import_phone(string $v): string
{
    return preg_match('/^[1-9]\d{8,9}$/', $v) ? '0' . $v : $v;
}

/** Đọc tệp đã tải lên -> danh sách dòng [vai_tro, dong, dữ liệu]. Lỗi cấu trúc tệp ghi vào $errors. */
function import_parse(string $path, array &$errors): array
{
    try {
        // Đọc tệp Excel; lỗi đọc tệp thì báo và dừng
        $book = xlsx_read($path, IMPORT_MAX_ROWS + 50);
    } catch (RuntimeException $e) {
        $errors[] = $e->getMessage();
        return [];
    }
    $byName = [];
    // Tìm sheet theo tên (không phân biệt hoa thường)
    foreach ($book as $name => $rows) $byName[import_key($name)] = $rows;
    $out = [];
    foreach (IMPORT_SHEETS as $role => $sheet) {
        $rows = $byName[import_key($sheet)] ?? null;
        if ($rows === null) continue;
        $first = array_key_first($rows);                              // giữ số dòng thật của Excel
        $head = $first === null ? [] : $rows[$first];
        unset($rows[$first]);
        $pos = [];
        // Dòng tiêu đề: xác định vị trí từng cột, thiếu cột nào thì báo lỗi
        foreach ($head as $i => $h) $pos[import_key($h)] = $i;
        $map = [];
        foreach (IMPORT_COLS[$role] as $k => $title) {
            if (!isset($pos[import_key($title)])) { $errors[] = "Sheet \"$sheet\" thiếu cột \"" . trim(str_replace('*', '', $title)) . '". Hãy dùng tệp mẫu.'; continue 2; }
            $map[$k] = $pos[import_key($title)];
        }
        // Các dòng dữ liệu: lấy giá trị theo cột, gộp khoảng trắng thừa
        foreach ($rows as $line => $r) {
            $d = [];
            foreach ($map as $k => $i) $d[$k] = trim(preg_replace('/\s+/u', ' ', (string)($r[$i] ?? '')));
            if (implode('', $d) === '') continue;                     // bỏ dòng trống
            $out[] = ['vai_tro' => $role, 'dong' => $line, 'd' => $d];
        }
    }
    // Tệp không có dữ liệu hoặc vượt số dòng cho phép
    if (!$out && !$errors) $errors[] = 'Không có dòng dữ liệu nào trong sheet "Học sinh".';
    if (count($out) > IMPORT_MAX_ROWS) { $errors[] = 'Tệp có ' . count($out) . ' dòng, vượt quá ' . IMPORT_MAX_ROWS . ' dòng mỗi lần nhập.'; $out = []; }
    return $out;
}

/**
 * Kiểm tra mọi dòng với dữ liệu hiện có và với nhau. Gắn vào mỗi dòng:
 * 'p' (hồ sơ đã chuẩn hóa), 'loi' (lỗi: không tạo), 'trung' (nghi trùng: tạo khi được đánh dấu).
 */
function import_check(array $items): array
{
    // Ghi nhớ các giá trị đã gặp ở các dòng trước để phát hiện trùng trong cùng tệp
    $seenUser = $seenMa = $seenPhone = $seenNameDob = [];
    foreach ($items as $i => $it) {
        $role = $it['vai_tro']; $d = $it['d']; $loi = []; $trung = [];
        $p = ['ho_ten' => $d['ho_ten'], 'ma' => strtoupper($d['ma']), 'dien_thoai' => import_phone($d['dien_thoai']), 'email' => $d['email']];
        $user = strtolower($d['ten_dang_nhap']);

        // Kiểm tra họ tên, tên đăng nhập (định dạng, đã tồn tại, trùng dòng khác), mã, điện thoại, email
        if ($p['ho_ten'] === '') $loi[] = 'Thiếu họ tên.';
        elseif (mb_strlen($p['ho_ten']) > 100) $loi[] = 'Họ tên quá 100 ký tự.';
        if ($user !== '' && !preg_match('/^[a-z0-9_.]{3,50}$/', $user)) $loi[] = 'Tên đăng nhập chỉ gồm 3–50 ký tự chữ thường không dấu, số, _ hoặc dấu chấm.';
        elseif ($user !== '' && q_val('SELECT 1 FROM tai_khoan WHERE ten_dang_nhap = ?', [$user])) $loi[] = "Tên đăng nhập $user đã tồn tại.";
        elseif ($user !== '' && isset($seenUser[$user])) $loi[] = "Tên đăng nhập $user trùng dòng {$seenUser[$user]}.";
        if ($p['ma'] !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-]{1,19}$/', $p['ma'])) $loi[] = 'Mã chỉ gồm chữ không dấu, số và dấu gạch.';
        elseif ($p['ma'] !== '' && q_val('SELECT 1 FROM ' . profile_table($role) . ' WHERE ma = ?', [$p['ma']])) $loi[] = "Mã {$p['ma']} đã được dùng.";
        elseif ($p['ma'] !== '' && isset($seenMa[$role . $p['ma']])) $loi[] = "Mã {$p['ma']} trùng dòng {$seenMa[$role . $p['ma']]}.";
        $p['phone'] = normalize_phone($p['dien_thoai']);
        if (!$p['phone']) $loi[] = $p['dien_thoai'] === '' ? 'Thiếu số điện thoại.' : 'Số điện thoại phải có 10–11 chữ số, bắt đầu bằng 0.';
        if ($p['email'] !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) $loi[] = 'Email không hợp lệ.';

        // Kiểm tra ngày sinh, người liên hệ, số liên hệ, ghi chú; hồ sơ mới ở trạng thái "Đang học"
        $p['ngay_sinh'] = import_date($d['ngay_sinh']);
        if ($p['ngay_sinh'] === '' || $p['ngay_sinh'] > date('Y-m-d') || $p['ngay_sinh'] < '1900-01-01') $loi[] = $d['ngay_sinh'] === '' ? 'Thiếu ngày sinh.' : 'Ngày sinh không hợp lệ (dạng 25/08/2010).';
        $p['nguoi_lien_he'] = mb_substr($d['nguoi_lien_he'], 0, 100);
        $p['sdt_lien_he'] = import_phone($d['sdt_lien_he']);
        $p['phone_lh'] = $p['sdt_lien_he'] === '' ? null : normalize_phone($p['sdt_lien_he']);
        if ($p['sdt_lien_he'] !== '' && !$p['phone_lh']) $loi[] = 'Số liên hệ không hợp lệ.';
        $p['ghi_chu'] = mb_substr($d['ghi_chu'], 0, 255);
        $p['trang_thai'] = 'dang_hoc';

        // Nghi trùng với người đã có, và giữa các dòng trong tệp
        if (!$loi) {
            foreach (q_all('SELECT h.ma, h.ho_ten FROM hoc_sinh h WHERE h.dien_thoai = ? OR h.sdt_lien_he = ? OR (h.ho_ten = ? AND h.ngay_sinh = ?) LIMIT 3',
                [$p['phone'], $p['phone'], $p['ho_ten'], $p['ngay_sinh']]) as $x) $trung[] = "{$x['ma']} – {$x['ho_ten']}";
            $nd = mb_strtolower($p['ho_ten']) . '|' . $p['ngay_sinh'];
            if (isset($seenNameDob[$nd])) $trung[] = "dòng {$seenNameDob[$nd]} (cùng họ tên, ngày sinh)";
            $seenNameDob[$nd] ??= $it['dong'];
            $pk = $role . $p['phone'];
            if (isset($seenPhone[$pk])) $trung[] = "dòng {$seenPhone[$pk]} (cùng số điện thoại)";
            $seenPhone[$pk] ??= $it['dong'];
        }
        // Lưu kết quả kiểm tra vào dòng
        if ($user !== '') $seenUser[$user] ??= $it['dong'];
        if ($p['ma'] !== '') $seenMa[$role . $p['ma']] ??= $it['dong'];
        $items[$i] += ['p' => $p, 'user' => $user, 'loi' => $loi, 'trung' => $trung];
    }
    return $items;
}

/** Tên đăng nhập tự tạo theo mã: HS-0412 -> hs0412 (thêm _2, _3... nếu đã có hoặc đã được dòng khác trong tệp đặt). */
function username_from_code(string $ma, array $reserved): string
{
    // Lấy mã viết thường làm tên, thêm hậu tố _2, _3... cho tới khi chưa ai dùng
    $base = substr(preg_replace('/[^a-z0-9_.]/', '', strtolower($ma)), 0, 45) ?: 'user';
    if (strlen($base) < 3) $base = str_pad($base, 3, '0');
    for ($n = 1, $name = $base; isset($reserved[$name]) || q_val('SELECT 1 FROM tai_khoan WHERE ten_dang_nhap = ?', [$name]); $name = $base . '_' . ++$n);
    return $name;
}

/* ================= XỬ LÝ ================= */
// Lỗi hiển thị và danh sách dòng đã kiểm tra
$errors = [];
$items = null;
// Xử lý các thao tác gửi lên
if (is_post()) {
    csrf_check();
    $action = post_str('action');

    if ($action === 'upload') {
        // Tải tệp lên: kiểm tra tệp .xlsx tối đa 2 MB, đọc các dòng, lưu vào phiên rồi chuyển sang bước xem trước
        [$err, $ext] = check_upload($_FILES['tep'] ?? null,
            ['xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']], 2 * 1048576);
        if ($err) $errors[] = $err === 'Chỉ nhận tệp XLSX.' ? 'Chỉ nhận tệp Excel .xlsx (tải tệp mẫu ở trên).' : $err;
        else {
            $rows = import_parse($_FILES['tep']['tmp_name'], $errors);
            if (!$errors) {
                $_SESSION['nhap_tk'] = ['ten_tep' => mb_substr(basename($_FILES['tep']['name']), 0, 120), 'rows' => $rows];
                redirect('admin/nhaptk.php?xem=1');
            }
        }
    }

    elseif ($action === 'create' && ($batch = $_SESSION['nhap_tk'] ?? null)) {
        // Kiểm tra lại với dữ liệu lúc bấm tạo (có thể đã thay đổi từ lúc xem trước)
        $items = import_check($batch['rows']);
        // Chọn các dòng sẽ tạo: dòng hợp lệ + dòng nghi trùng đã đánh dấu "Vẫn tạo"
        $force = array_flip(array_map('intval', (array)($_POST['van_tao'] ?? [])));
        $todo = array_filter($items, fn($it, $i) => !$it['loi'] && (!$it['trung'] || isset($force[$i])), ARRAY_FILTER_USE_BOTH);
        if (!$todo) $errors[] = 'Không có dòng nào để tạo.';
        else {
            try {
                // Tạo tất cả trong một giao dịch: mỗi dòng một hồ sơ + một tài khoản mật khẩu tạm (phải đổi khi đăng nhập)
                $reserved = array_flip(array_filter(array_column($todo, 'user')));
                $made = tx(function () use ($todo, $reserved) {
                    $made = [];
                    foreach ($todo as $it) {
                        $role = $it['vai_tro'];
                        [$pid, $ma] = save_profile($role, $it['p'], null);
                        $user = $it['user'] !== '' ? $it['user'] : username_from_code($ma, $reserved);
                        $pw = temp_password();
                        q('INSERT INTO tai_khoan (ten_dang_nhap, mat_khau, ho_ten, vai_tro, hoc_sinh_id, giao_vien_id, phai_doi_mk) VALUES (?,?,?,?,?,?,1)',
                            [$user, password_hash($pw, PASSWORD_DEFAULT), $it['p']['ho_ten'], $role,
                             $role === 'hocsinh' ? $pid : null, $role === 'giaovien' ? $pid : null]);
                        $made[] = ['id' => (int)db()->lastInsertId(), 'pw' => $pw, 'user' => $user, 'ma' => $ma, 'ten' => $it['p']['ho_ten'], 'vai_tro' => $role];
                    }
                    return $made;
                });
            } catch (PDOException $e) {
                if (!is_duplicate($e)) throw $e;
                $errors[] = 'Tên đăng nhập hoặc mã vừa bị người khác dùng trong lúc tạo. Không tài khoản nào được tạo, hãy tải tệp lên lại.';
                $made = [];
            }
            // Tạo xong: ghi nhật ký từng tài khoản, chuyển sang trang in phiếu
            if ($made) {
                foreach ($made as $m) write_log('Tạo tài khoản', $m['user'], label('vai_tro', $m['vai_tro']) . " – {$m['ten']} ({$m['ma']}) · nhập từ Excel · cấp mật khẩu tạm");
                unset($_SESSION['nhap_tk']);
                $_SESSION['phieu_lo'] = ['luc' => date('Y-m-d H:i:s'), 'ds' => array_map(fn($m) => ['id' => $m['id'], 'pw' => $m['pw']], $made)];
                $skip = count($items) - count($made);
                flash('ok', 'Đã tạo ' . count($made) . ' tài khoản' . ($skip ? ", bỏ qua $skip dòng" : '') . '. In phiếu bên dưới và giao cho từng người.');
                redirect('admin/nhaptk.php?phieu=1');
            }
        }
    }

    // Hủy bước xem trước để chọn tệp khác
    elseif ($action === 'cancel') {
        unset($_SESSION['nhap_tk']);
        redirect('admin/nhaptk.php');
    }
}

// Phiếu hàng loạt: lấy ra khỏi phiên ngay -> tải lại trang không hiện lại mật khẩu
$slips = [];
if (get_str('phieu')) {
    header('Cache-Control: no-store');
    if ($lo = $_SESSION['phieu_lo'] ?? null) {
        unset($_SESSION['phieu_lo']);
        foreach ($lo['ds'] as $s) {
            if ($acc = q_one('SELECT * FROM tai_khoan WHERE id = ?', [$s['id']])) $slips[] = slip_html($acc, account_profile($acc), $s['pw'], 'Cấp tài khoản mới', $lo['luc']);
        }
    }
}

// Đang ở bước xem trước: kiểm tra lại các dòng đã tải lên
$batch = $_SESSION['nhap_tk'] ?? null;
if ($batch && $items === null && get_str('xem')) $items = import_check($batch['rows']);

// Hiển thị trang
render_header('Nhập file', 'admin/taikhoan.php');
echo page_head('Nhập file');

// Trang phiếu: nút in và các phiếu (mỗi phiếu một trang khi in)
if ($slips) {
    echo '<div class="tools no-print"><button type="button" class="btn" onclick="window.print()">In ' . count($slips) . ' phiếu</button>'
        . '<a class="btn ghost" href="' . e(url('admin/taikhoan.php')) . '">Về danh sách tài khoản</a></div>'
        . implode('', $slips);
    render_footer();
    exit;
}

$back = e(url('admin/taikhoan.php?form=new'));
if ($items) {
    // Bước xem trước: đếm số dòng hợp lệ / nghi trùng / lỗi, mỗi dòng hiện tình trạng và lý do
    $ok = count(array_filter($items, fn($it) => !$it['loi'] && !$it['trung']));
    $warn = count(array_filter($items, fn($it) => !$it['loi'] && $it['trung']));
    $bad = count($items) - $ok - $warn;
    $rows = [];
    foreach ($items as $i => $it) {
        $p = $it['p'];
        if ($it['loi']) $state = tag('Lỗi', 'r') . '<div class="note">' . implode('<br>', array_map('e', $it['loi'])) . '</div>';
        elseif ($it['trung']) $state = tag('Nghi trùng', 'y') . '<div class="note">Trùng với ' . e(implode('; ', $it['trung'])) . '</div>'
            . '<label style="font-weight:500;margin-top:4px"><input type="checkbox" name="van_tao[]" value="' . $i . '" style="width:auto"> Vẫn tạo</label>';
        else $state = tag('Hợp lệ', 'g');
        $rows[] = [
            e($it['dong']),
            $it['user'] !== '' ? e($it['user']) : '<span class="note">theo mã</span>',
            e($p['ho_ten'] ?: '—'),
            $p['ma'] !== '' ? e($p['ma']) : '<span class="note">tự cấp</span>',
            e($p['phone'] ? fmt_phone($p['phone']) : ($p['dien_thoai'] ?: '—')),
            e($p['ngay_sinh'] ? fmt_date($p['ngay_sinh']) : ($it['d']['ngay_sinh'] ?: '—')),
            $state,
        ];
    }
    // Bảng xem trước kèm nút Tạo tài khoản và Chọn tệp khác
    echo panel('Xem trước · ' . $batch['ten_tep'],
        errors_html($errors)
        . '<p>' . tag("$ok hợp lệ", 'g') . ' ' . ($warn ? tag("$warn nghi trùng", 'y') . ' ' : '') . ($bad ? tag("$bad lỗi", 'r') : '') . '</p>'
        . '<form method="post">' . csrf_field()
        . table(['Dòng', 'Tên đăng nhập', 'Họ tên', 'Mã', 'Điện thoại', 'Ngày sinh', 'Tình trạng'], $rows)
        . '<div class="tools" style="margin-top:14px">'
        . '<button class="btn" name="action" value="create"' . ($ok + $warn ? '' : ' disabled')
        . ' onclick="return confirm(\'Tạo tài khoản cho các dòng hợp lệ và các dòng nghi trùng đã đánh dấu?\')">Tạo tài khoản</button>'
        . '<button class="btn ghost" name="action" value="cancel">Chọn tệp khác</button></div></form>');
    render_footer();
    exit;
}

// Bước đầu: tải tệp mẫu và chọn tệp để tải lên
echo panel('Tệp Excel tài khoản học sinh', errors_html($errors)
    . '<div class="tools"><a class="btn ghost" href="?mau=1">Tải tệp mẫu</a></div>'
    . '<form method="post" enctype="multipart/form-data" class="form" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="upload">'
    . '<div class="full"><label for="tep">Tệp Excel (.xlsx)</label><input type="file" id="tep" name="tep" accept=".xlsx" required></div>'
    . '<div class="full"><button class="btn" type="submit">Tải lên &amp; xem trước</button> <a class="btn ghost" href="' . $back . '">Hủy</a></div></form>');
render_footer();
