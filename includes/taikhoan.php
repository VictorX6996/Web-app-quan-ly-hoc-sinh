<?php
// Dùng chung cho tạo tài khoản lẻ (admin/taikhoan.php) và nhập hàng loạt từ Excel (admin/nhaptk.php).

/** Mật khẩu tạm 10 ký tự, có chữ và số, bỏ các ký tự dễ nhầm (0/O, 1/l/I). */
function temp_password(): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ'; $num = '23456789'; $all = $abc . $num;
    // Bảo đảm có ít nhất một chữ và một số, thêm 8 ký tự ngẫu nhiên rồi xáo trộn thứ tự
    $p = [$abc[random_int(0, strlen($abc) - 1)], $num[random_int(0, strlen($num) - 1)]];
    for ($i = 0; $i < 8; $i++) $p[] = $all[random_int(0, strlen($all) - 1)];
    for ($i = count($p) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$p[$i], $p[$j]] = [$p[$j], $p[$i]]; }
    return implode('', $p);
}

/** Bảng hồ sơ ứng với vai trò. */
function profile_table(string $role): ?string
{
    return ['hocsinh' => 'hoc_sinh', 'giaovien' => 'giao_vien'][$role] ?? null;
}

/** Hồ sơ đang gắn với tài khoản (null với quản trị viên). */
function account_profile(array $acc): ?array
{
    if ($acc['hoc_sinh_id']) return q_one('SELECT * FROM hoc_sinh WHERE id = ?', [$acc['hoc_sinh_id']]);
    if ($acc['giao_vien_id']) return q_one('SELECT * FROM giao_vien WHERE id = ?', [$acc['giao_vien_id']]);
    return null;
}

/** Thêm mới hoặc cập nhật hồ sơ; trả về [id, mã]. */
function save_profile(string $role, array $p, ?array $cur): array
{
    // Hồ sơ học sinh: mã tự sinh HS-xxxx nếu để trống; có hồ sơ cũ thì cập nhật, chưa có thì thêm mới
    if ($role === 'hocsinh') {
        $ma = $p['ma'] !== '' ? $p['ma'] : ($cur['ma'] ?? next_code('hoc_sinh', 'HS-', 4));
        $vals = [$ma, $p['ho_ten'], $p['ngay_sinh'], $p['phone'], $p['email'] ?: null,
                 $p['nguoi_lien_he'] ?: null, $p['phone_lh'], $p['trang_thai'], $p['ghi_chu'] ?: null];
        if ($cur) {
            q('UPDATE hoc_sinh SET ma=?, ho_ten=?, ngay_sinh=?, dien_thoai=?, email=?, nguoi_lien_he=?, sdt_lien_he=?, trang_thai=?, ghi_chu=? WHERE id=?', [...$vals, $cur['id']]);
            return [(int)$cur['id'], $ma];
        }
        q('INSERT INTO hoc_sinh (ma, ho_ten, ngay_sinh, dien_thoai, email, nguoi_lien_he, sdt_lien_he, trang_thai, ghi_chu) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
        return [(int)db()->lastInsertId(), $ma];
    }
    // Hồ sơ giáo viên: mã tự sinh GV-xxx nếu để trống; cập nhật hoặc thêm mới
    $ma = $p['ma'] !== '' ? $p['ma'] : ($cur['ma'] ?? next_code('giao_vien', 'GV-', 3));
    $vals = [$ma, $p['ho_ten'], $p['phone'], $p['email'] ?: null, $p['chuyen_mon'] ?: null, $p['trang_thai']];
    if ($cur) {
        q('UPDATE giao_vien SET ma=?, ho_ten=?, dien_thoai=?, email=?, chuyen_mon=?, trang_thai=? WHERE id=?', [...$vals, $cur['id']]);
        return [(int)$cur['id'], $ma];
    }
    q('INSERT INTO giao_vien (ma, ho_ten, dien_thoai, email, chuyen_mon, trang_thai) VALUES (?,?,?,?,?,?)', $vals);
    return [(int)db()->lastInsertId(), $ma];
}

/** Địa chỉ trang đăng nhập dễ đọc (dấu cách thay cho %20); trình duyệt vẫn mở đúng khi gõ lại. */
function login_url_text(): string
{
    return rawurldecode(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://'
        . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('login.php'));
}

/** Phiếu thông tin đăng nhập (in được; nhiều phiếu thì mỗi phiếu một trang khi in). */
function slip_html(array $acc, ?array $hoSo, string $pw, string $why, string $luc): string
{
    // Bảng thông tin đăng nhập + các bước hướng dẫn đổi mật khẩu
    $line = fn($k, $v) => '<tr><th>' . e($k) . '</th><td>' . $v . '</td></tr>';
    return '<div class="panel phieu">'
        . '<h2 style="margin:0 0 4px">' . e(APP_NAME) . ' – Phiếu thông tin đăng nhập</h2>'
        . '<p class="note" style="margin:0 0 14px">' . e($why) . ' · ' . e(fmt_date($luc, 'H:i d/m/Y')) . '</p>'
        . '<table class="phieu-tb">'
        . $line('Họ tên', e($acc['ho_ten']))
        . $line('Vai trò', e(label('vai_tro', $acc['vai_tro'])))
        . (!empty($hoSo['ma']) ? $line('Mã', e($hoSo['ma'])) : '')
        . $line('Địa chỉ đăng nhập', '<b>' . e(login_url_text()) . '</b>')
        . $line('Tên đăng nhập', '<b style="font-size:18px">' . e($acc['ten_dang_nhap']) . '</b>')
        . $line('Mật khẩu tạm', '<b style="font-size:18px;font-family:monospace;letter-spacing:1px">' . e($pw) . '</b>')
        . '</table>'
        . '<ol style="margin:14px 0 0;padding-left:20px;line-height:1.6">'
        . '<li>Đăng nhập bằng tên đăng nhập và mật khẩu tạm ở trên.</li>'
        . '<li>Hệ thống yêu cầu đặt <b>mật khẩu mới</b> (tối thiểu 8 ký tự, có chữ và số) trước khi dùng các chức năng khác.</li>'
        . '<li>Sau khi đổi, mật khẩu tạm hết hiệu lực. Không chia sẻ mật khẩu cho người khác.</li>'
        . '<li>Quên mật khẩu: liên hệ trung tâm để được cấp lại.</li></ol></div>';
}
