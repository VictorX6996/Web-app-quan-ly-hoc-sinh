<?php
// Đăng nhập, đăng xuất và phân quyền theo vai trò.
//
// Mỗi yêu cầu đều đọc lại tài khoản từ CSDL: nếu quản trị viên khóa tài khoản
// hoặc đặt lại mật khẩu (tăng phien_ban_quyen), phiên cũ bị đăng xuất ngay ở yêu cầu kế tiếp.

// Trang chủ của từng vai trò sau khi đăng nhập
const ROLE_HOME = [
    'admin'    => 'admin/index.php',
    'giaovien' => 'giaovien/index.php',
    'hocsinh'  => 'hocsinh/index.php',
];

/**
 * Hồ sơ gắn với tài khoản đã dừng hoạt động: giáo viên "Nghỉ việc", học sinh "Ngừng học" không được đăng nhập
 * (giáo viên tạm nghỉ, học sinh bảo lưu vẫn vào xem được). Trả về thông báo, hoặc null nếu được phép.
 */
function profile_block(array $acc): ?string
{
    if ($acc['vai_tro'] === 'giaovien' && $acc['giao_vien_id']
        && q_val('SELECT trang_thai FROM giao_vien WHERE id = ?', [$acc['giao_vien_id']]) === 'nghi_viec') {
        return 'Hồ sơ giáo viên của bạn ở trạng thái "Nghỉ việc" nên không đăng nhập được. Vui lòng liên hệ quản trị viên.';
    }
    if ($acc['vai_tro'] === 'hocsinh' && $acc['hoc_sinh_id']
        && q_val('SELECT trang_thai FROM hoc_sinh WHERE id = ?', [$acc['hoc_sinh_id']]) === 'ngung_hoc') {
        return 'Hồ sơ học sinh của bạn ở trạng thái "Ngừng học" nên không đăng nhập được. Vui lòng liên hệ trung tâm.';
    }
    return null;
}

/** Tài khoản đang đăng nhập (đã kiểm tra lại với CSDL), hoặc null. */
function current_user(): ?array
{
    // Lưu kết quả để mỗi yêu cầu chỉ truy vấn tài khoản một lần
    static $user = false;
    if ($user !== false) return $user;

    // Chưa đăng nhập thì không có tài khoản
    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) return $user = null;

    $row = q_one('SELECT id, ten_dang_nhap, ho_ten, vai_tro, hoc_sinh_id, giao_vien_id, trang_thai, phien_ban_quyen, phai_doi_mk
                  FROM tai_khoan WHERE id = ?', [$uid]);

    // Phiên hợp lệ khi: tài khoản còn hoạt động, đúng vai trò, quyền chưa đổi và chưa quá thời gian chờ
    $idle = time() - (int)($_SESSION['last_activity'] ?? 0);
    $valid = $row
        && $row['trang_thai'] === 'hoat_dong'
        && $row['vai_tro'] === ($_SESSION['role'] ?? null)
        && (int)$row['phien_ban_quyen'] === (int)($_SESSION['pv'] ?? -1)
        && $idle <= SESSION_IDLE_MIN * 60;
    $blocked = $valid ? profile_block($row) : null;

    // Phiên không còn hợp lệ: đăng xuất và báo lý do
    if (!$valid || $blocked) {
        $reason = $blocked ?? (!$row || $row['trang_thai'] !== 'hoat_dong' ? 'Tài khoản đã bị khóa hoặc không còn tồn tại.'
            : ($idle > SESSION_IDLE_MIN * 60 ? 'Phiên làm việc đã hết hạn, vui lòng đăng nhập lại.'
            : 'Quyền của tài khoản đã thay đổi, vui lòng đăng nhập lại.'));
        end_session();
        flash('info', $reason);
        return $user = null;
    }

    // Ghi nhận lần thao tác mới nhất để tính thời gian chờ
    $_SESSION['last_activity'] = time();
    return $user = $row;
}

/**
 * Kiểm tra đăng nhập. Trả về [tài khoản|null, thông báo lỗi|null].
 */
function attempt_login(string $username, string $password): array
{
    // Kiểm tra đã nhập đủ tên đăng nhập và mật khẩu
    $generic = 'Tên đăng nhập hoặc mật khẩu không đúng.';
    $username = trim($username);
    if ($username === '' || $password === '') {
        return [null, 'Vui lòng nhập tên đăng nhập và mật khẩu.'];
    }

    // Tìm tài khoản theo tên đăng nhập
    $acc = q_one('SELECT * FROM tai_khoan WHERE ten_dang_nhap = ?', [$username]);

    if (!$acc) {
        // So mật khẩu với hash giả để thời gian phản hồi giống trường hợp có tài khoản.
        password_verify($password, '$2y$12$A495HKJlMhEoiyDZuGqc3.uewhhHUpYWAnsLq.wSJeTyDxYkNnEyW');
        write_log('Đăng nhập thất bại', $username, 'Không có tài khoản', []);
        return [null, $generic];
    }

    // Tài khoản đang bị tạm khóa do sai mật khẩu nhiều lần
    if ($acc['tam_khoa_den'] && strtotime($acc['tam_khoa_den']) > time()) {
        $min = (int)ceil((strtotime($acc['tam_khoa_den']) - time()) / 60);
        return [null, "Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau $min phút."];
    }

    // Sai mật khẩu: tăng số lần sai, đủ số lần thì tạm khóa
    if (!password_verify($password, $acc['mat_khau'])) {
        $fails = (int)$acc['so_lan_sai'] + 1;
        if ($fails >= LOGIN_MAX_FAILS) {
            q('UPDATE tai_khoan SET so_lan_sai = 0, tam_khoa_den = NOW() + INTERVAL ? MINUTE WHERE id = ?',
                [LOGIN_LOCK_MINUTES, $acc['id']]);
            write_log('Tạm khóa đăng nhập', $acc['ten_dang_nhap'], "Sai mật khẩu $fails lần", []);
            return [null, 'Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau ' . LOGIN_LOCK_MINUTES . ' phút.'];
        }
        q('UPDATE tai_khoan SET so_lan_sai = ? WHERE id = ?', [$fails, $acc['id']]);
        write_log('Đăng nhập thất bại', $acc['ten_dang_nhap'], 'Sai mật khẩu', []);
        return [null, $generic];
    }

    // Mật khẩu đúng: mới cho biết tài khoản bị khóa (tránh lộ trạng thái cho người đoán mò).
    if ($acc['trang_thai'] !== 'hoat_dong') {
        write_log('Đăng nhập bị chặn', $acc['ten_dang_nhap'], 'Tài khoản bị khóa', []);
        return [null, 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.'];
    }

    // Giáo viên / học sinh phải gắn hồ sơ (CHECK trong CSDL đã bảo đảm, kiểm tra lại cho chắc).
    if (($acc['vai_tro'] === 'giaovien' && !$acc['giao_vien_id']) || ($acc['vai_tro'] === 'hocsinh' && !$acc['hoc_sinh_id'])) {
        return [null, 'Tài khoản chưa được gắn hồ sơ. Vui lòng liên hệ quản trị viên.'];
    }
    if ($msg = profile_block($acc)) {
        write_log('Đăng nhập bị chặn', $acc['ten_dang_nhap'], 'Hồ sơ đã dừng hoạt động', []);
        return [null, $msg];
    }

    // Đăng nhập thành công: cập nhật lại hash nếu thuật toán đổi, xóa đếm sai, ghi thời điểm đăng nhập
    if (password_needs_rehash($acc['mat_khau'], PASSWORD_DEFAULT)) {
        q('UPDATE tai_khoan SET mat_khau = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $acc['id']]);
    }
    q('UPDATE tai_khoan SET so_lan_sai = 0, tam_khoa_den = NULL, dang_nhap_cuoi = NOW() WHERE id = ?', [$acc['id']]);

    return [$acc, null];
}

// Lưu tài khoản vào phiên sau khi đăng nhập thành công (kèm mã CSRF mới)
function login_user(array $acc): void
{
    session_regenerate_id(true);              // chống cố định phiên
    $_SESSION = [
        'uid'           => (int)$acc['id'],
        'role'          => $acc['vai_tro'],
        'pv'            => (int)$acc['phien_ban_quyen'],
        'last_activity' => time(),
        'csrf'          => bin2hex(random_bytes(32)),
    ];
    write_log('Đăng nhập', $acc['ten_dang_nhap'], null, $acc);
}

// Xóa dữ liệu phiên và cấp ID phiên mới
function end_session(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

// Đăng xuất: ghi nhật ký rồi xóa phiên
function logout_user(): void
{
    $u = current_user();
    if ($u) write_log('Đăng xuất', $u['ten_dang_nhap'], null, $u);
    end_session();
}

/** Trang chủ theo vai trò. */
function home_path(string $role): string
{
    return ROLE_HOME[$role] ?? 'login.php';
}

/** Bắt buộc đăng nhập; trả về tài khoản. */
function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('login.php');
    // Đang dùng mật khẩu tạm do quản trị viên cấp: chỉ được vào trang đổi mật khẩu (và đăng xuất)
    if ($u['phai_doi_mk'] && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['matkhau.php', 'logout.php'], true)) {
        flash('info', 'Bạn đang dùng mật khẩu tạm do trung tâm cấp. Hãy đặt mật khẩu mới để tiếp tục.');
        redirect('matkhau.php');
    }
    return $u;
}

/**
 * Bắt buộc đúng vai trò. Sai vai trò -> 403 (không chuyển hướng ngầm,
 * để thấy rõ khi có ai cố truy cập trang không thuộc quyền).
 */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['vai_tro'], $roles, true)) {
        write_log('Truy cập trái quyền', $_SERVER['REQUEST_URI'] ?? '', null, $u);
        http_response_code(403);
        render_header('Không có quyền truy cập', '');
        echo '<h1>Không có quyền truy cập</h1><p class="note">Trang này không thuộc phạm vi vai trò '
            . e(label('vai_tro', $u['vai_tro'])) . '.</p><p><a class="btn" href="' . e(url(home_path($u['vai_tro']))) . '">Về trang của tôi</a></p>';
        render_footer();
        exit;
    }
    return $u;
}
