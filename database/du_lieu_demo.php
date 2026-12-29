<?php
// Nạp dữ liệu mẫu (giáo viên, học sinh, lớp, điểm danh, điểm) cho một trung tâm MỚI để demo.
//   DEMO_PASS='mat-khau' php database/du_lieu_demo.php
// Mọi tài khoản giáo viên và học sinh mẫu dùng chung mật khẩu trong DEMO_PASS. Không chạy nếu đã có dữ liệu.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/migrate.php';

$pw = (string)getenv('DEMO_PASS');
if (strlen($pw) < 8 || !preg_match('/[a-z]/i', $pw) || !preg_match('/\d/', $pw)) { fwrite(STDERR, "Đặt DEMO_PASS từ 8 ký tự, có chữ và số.\n"); exit(1); }
if (q_val('SELECT (SELECT COUNT(*) FROM hoc_sinh) + (SELECT COUNT(*) FROM giao_vien) + (SELECT COUNT(*) FROM lop_hoc) + (SELECT COUNT(*) FROM khoa_hoc)')) {
    fwrite(STDERR, "Đã có dữ liệu nên không nạp. Tạo tài khoản ở trang Tài khoản của quản trị viên.\n"); exit(1);
}

db()->beginTransaction();
try {
    foreach (sql_statements((string)file_get_contents(__DIR__ . '/seed.sql')) as $sql) {
        if (preg_match('/^USE\s/i', $sql)) continue;
        // Quản trị viên của trung tâm đã có sẵn; phòng học có thể đã được tạo cùng cấu trúc
        $sql = preg_replace('/^INSERT INTO (tai_khoan|phong_hoc|ngay_nghi)\b/', 'INSERT IGNORE INTO $1', $sql);
        db()->exec($sql);
    }
    q("UPDATE tai_khoan SET mat_khau = ?, phai_doi_mk = 0 WHERE vai_tro <> 'admin'", [password_hash($pw, PASSWORD_DEFAULT)]);
    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    throw $e;
}
echo "Đã nạp dữ liệu mẫu. Giáo viên: gv_chau. Học sinh: hs0412.\n";
