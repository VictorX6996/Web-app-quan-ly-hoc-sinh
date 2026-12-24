<?php
// Sao lưu & phục hồi CSDL. Trước mỗi lần phục hồi, hệ thống tự sao lưu dữ liệu hiện tại để có thể quay lại.
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/backup.php';
require_once APP_ROOT . '/includes/zip.php';
require_once APP_ROOT . '/includes/migrate.php';
// Chỉ quản trị viên được vào
$u = require_role('admin');

/* ---------- Tải tệp sao lưu ---------- */
if (($name = get_str('tai', 120)) !== '') {
    // Chỉ tải tệp sao lưu hợp lệ, ghi nhật ký rồi gửi tệp về trình duyệt
    if (!backup_name_ok($name)) { flash('err', 'Không tìm thấy tệp sao lưu.'); redirect('admin/saoluu.php'); }
    write_log('Tải bản sao lưu', $name);
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize(BACKUP_DIR . '/' . $name));
    header('Cache-Control: private, no-store');
    readfile(BACKUP_DIR . '/' . $name);
    exit;
}

/** Phục hồi + ghi nhật ký vào CSDL vừa phục hồi. */
function do_restore(string $name, array $u): void
{
    // Sao lưu dữ liệu hiện tại trước để có thể quay lại
    $safety = backup_create('truoc_phuc_hoi');
    try {
        $n = backup_restore(BACKUP_DIR . '/' . $name, SAAS_MODE);
        // Bản sao lưu có thể từ phiên bản cũ hơn: chạy nốt các thay đổi cấu trúc còn thiếu
        if (SAAS_MODE) migrate(db());
    } catch (Throwable $e) {
        // Phục hồi dở dang -> quay về dữ liệu ngay trước đó
        backup_restore(BACKUP_DIR . '/' . $safety, SAAS_MODE);
        flash('err', 'Phục hồi thất bại, dữ liệu đã được đưa về trạng thái trước khi phục hồi. Chi tiết: ' . $e->getMessage());
        redirect('admin/saoluu.php');
    }
    // Tài khoản đang dùng có thể không tồn tại trong bản sao lưu -> ghi nhật ký không gắn tài khoản
    $exists = q_val('SELECT 1 FROM tai_khoan WHERE id = ?', [$u['id']]);
    q('INSERT INTO nhat_ky (tai_khoan_id, ten_dang_nhap, hanh_dong, doi_tuong, chi_tiet, ip) VALUES (?,?,?,?,?,?)',
        [$exists ? $u['id'] : null, $u['ten_dang_nhap'], 'Phục hồi dữ liệu', $name, "$n câu lệnh · bản dự phòng trước đó: $safety", client_ip()]);
    flash('ok', "Đã phục hồi dữ liệu từ $name. Bản dữ liệu ngay trước khi phục hồi được lưu là $safety. Nếu tài khoản của bạn đã thay đổi trong bản sao lưu, bạn sẽ cần đăng nhập lại.");
    redirect('admin/saoluu.php');
}

// Xử lý các thao tác gửi lên
if (is_post()) {
    csrf_check();
    $action = post_str('action');

    /* ---------- Mang sang máy khác: cập nhật database/du_lieu.sql (+ tải cả dự án dạng .zip) ---------- */
    if ($action === 'snapshot' || $action === 'zip') {
        // Khách thuê không được tải mã nguồn của phần mềm
        if (SAAS_MODE) { http_response_code(403); exit('Chức năng này không có trong phiên bản thuê dịch vụ.'); }
        $kb = number_format(snapshot_write() / 1024, 0, ',', '.') . ' KB';
        write_log('Đóng gói dữ liệu', 'database/du_lieu.sql', $kb . ($action === 'zip' ? ' · tải dự án .zip' : ''));
        if ($action === 'snapshot') { flash('ok', "Đã cập nhật dữ liệu đóng gói ($kb)."); redirect('admin/saoluu.php'); }
        // Tải dự án: nén cả thư mục dự án rồi gửi tệp .zip về trình duyệt
        $zipPath = project_zip();
        $root = basename(APP_ROOT);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $root) . '_' . date('Ymd_His') . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        header('Cache-Control: private, no-store');
        readfile($zipPath);
        unlink($zipPath);
        exit;
    }

    // Sao lưu ngay
    if ($action === 'backup') {
        $name = backup_create();
        write_log('Sao lưu cơ sở dữ liệu', $name, number_format(filesize(BACKUP_DIR . '/' . $name) / 1024, 0) . ' KB');
        flash('ok', "Đã sao lưu: $name.");
        redirect('admin/saoluu.php');
    }

    // Phục hồi từ bản sao lưu trên máy chủ (phải đánh dấu xác nhận, tệp phải hợp lệ)
    if ($action === 'restore') {
        $name = post_str('ten', 120);
        if (empty($_POST['xac_nhan'])) flash('err', 'Đánh dấu ô xác nhận ghi đè dữ liệu hiện tại trước khi phục hồi.');
        elseif (!backup_name_ok($name)) flash('err', 'Không tìm thấy tệp sao lưu.');
        elseif ($err = backup_validate(BACKUP_DIR . '/' . $name)) flash('err', $err);
        else do_restore($name, $u);
        redirect('admin/saoluu.php');
    }

    // Phục hồi từ tệp .sql tải lên: kiểm tra tệp, lưu vào backups/ rồi phục hồi
    if ($action === 'upload') {
        $f = $_FILES['tep'] ?? null;
        if (empty($_POST['xac_nhan'])) flash('err', 'Đánh dấu ô xác nhận ghi đè dữ liệu hiện tại trước khi phục hồi.');
        elseif (!$f || !is_array($f) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) flash('err', 'Chọn tệp sao lưu (.sql) hợp lệ.');
        elseif (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'sql') flash('err', 'Chỉ nhận tệp .sql.');
        elseif ($err = backup_validate($f['tmp_name'])) flash('err', $err);
        else {
            if (!is_dir(BACKUP_DIR)) mkdir(BACKUP_DIR, 0775, true);
            $name = 'songka_' . date('Ymd_His') . '_tai_len.sql';
            move_uploaded_file($f['tmp_name'], BACKUP_DIR . '/' . $name);
            do_restore($name, $u);
        }
        redirect('admin/saoluu.php');
    }

    // Xóa một bản sao lưu
    if ($action === 'delete') {
        $name = post_str('ten', 120);
        if (backup_name_ok($name) && unlink(BACKUP_DIR . '/' . $name)) {
            write_log('Xóa bản sao lưu', $name);
            flash('ok', "Đã xóa $name.");
        } else {
            flash('err', 'Không xóa được tệp.');
        }
        redirect('admin/saoluu.php');
    }
}

/**
 * Nén cả dự án (kèm database/du_lieu.sql vừa cập nhật) vào tệp tạm, trả về đường dẫn.
 * Bỏ thư mục .git và các bản sao lưu cũ trong backups/ (giữ tệp chặn truy cập .htaccess).
 */
function project_zip(): string
{
    set_time_limit(600);
    $path = tempnam(sys_get_temp_dir(), 'skzip');
    $zip = zip_writer($path);
    $root = str_replace('\\', '/', realpath(APP_ROOT));
    $prefix = basename($root) . '/';
    // Duyệt mọi tệp và thư mục của dự án, thêm vào zip dưới thư mục gốc cùng tên dự án
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($root)), '/');
        if ($rel === '.git' || str_starts_with($rel, '.git/') || str_ends_with($rel, '.tmp')) continue;
        if (str_starts_with($rel, 'backups/') && $rel !== 'backups/.htaccess') continue;
        if ($f->isDir()) $zip->addEmptyDir($prefix . $rel);
        else $zip->addFile($f->getPathname(), $prefix . $rel);
    }
    $zip->close();
    return $path;
}

// Danh sách bản sao lưu (mới nhất trước)
$files = [];
foreach (glob(BACKUP_DIR . '/songka_*.sql') ?: [] as $p) $files[] = ['ten' => basename($p), 'tg' => filemtime($p), 'kt' => filesize($p)];
usort($files, fn($a, $b) => $b['tg'] <=> $a['tg']);
$opts = array_column(array_map(fn($f) => ['k' => $f['ten'], 'v' => $f['ten'] . ' · ' . date('d/m/Y H:i', $f['tg'])], $files), 'v', 'k');
$confirm = '<label style="font-weight:500"><input type="checkbox" name="xac_nhan" value="1" style="width:auto" required> Tôi hiểu dữ liệu hiện tại sẽ bị ghi đè</label>';
$size = fn($b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format($b / 1024, 0, ',', '.') . ' KB';

// Hiển thị: khung Sao lưu, khung Phục hồi, bảng các bản sao lưu
render_header('Sao lưu & phục hồi', 'admin/saoluu.php');
echo page_head('Sao lưu & phục hồi');
echo '<div class="cols">';
echo panel('Sao lưu', '<p>Xuất toàn bộ cơ sở dữ liệu ra tệp .sql để dự phòng. Tệp được lưu trên máy chủ (thư mục <code>backups/</code>, chặn truy cập trực tiếp) và tải về được.</p>'
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="backup"><button class="btn" type="submit">Sao lưu ngay</button></form>'
);
echo panel('Phục hồi', '<p>Chọn tệp sao lưu hợp lệ. Dữ liệu hiện tại sẽ bị ghi đè.</p>'
    . ($opts ? '<form method="post" class="form" style="border:0;padding:0;grid-template-columns:1fr" onsubmit="return confirm(\'Phục hồi sẽ ghi đè toàn bộ dữ liệu hiện tại. Tiếp tục?\')">' . csrf_field()
        . '<input type="hidden" name="action" value="restore">' . select_field('ten', 'Bản sao lưu trên máy chủ', $opts, '') . $confirm
        . '<div><button class="btn ghost" type="submit">Phục hồi dữ liệu</button></div></form><hr style="border:0;border-top:1px solid var(--line);margin:16px 0">' : '')
    . '<form method="post" enctype="multipart/form-data" class="form" style="border:0;padding:0;grid-template-columns:1fr" onsubmit="return confirm(\'Phục hồi sẽ ghi đè toàn bộ dữ liệu hiện tại. Tiếp tục?\')">' . csrf_field()
    . '<input type="hidden" name="action" value="upload"><div><label for="tep">Hoặc tải lên tệp .sql đã sao lưu trước đó</label><input id="tep" type="file" name="tep" accept=".sql" required></div>'
    . $confirm . '<div><button class="btn ghost" type="submit">Tải lên & phục hồi</button></div></form>');
echo '</div>';

echo panel('Các bản sao lưu', table(['Tệp', 'Ngày', 'Dung lượng', ''], array_map(fn($f) => [
    e($f['ten']), e(date('d/m/Y H:i', $f['tg'])), e($size($f['kt'])),
    '<a class="btn sm ghost" href="?tai=' . e(rawurlencode($f['ten'])) . '">Tải xuống</a> '
    . action_button('delete', ['ten' => $f['ten']], 'Xóa', 'btn sm ghost', "Xóa vĩnh viễn {$f['ten']}? Không khôi phục lại được."),
], $files), 'Chưa có bản sao lưu nào.'));
render_footer();
