<?php
// Cài / nạp lại dữ liệu cho máy mới: kiểm tra môi trường rồi tạo CSDL từ database/du_lieu.sql.
// Chạy bằng CAI_DAT.bat ở thư mục dự án, hoặc:  C:\xampp\php\php.exe database\cai_dat.php [--yes]
// Nếu máy đã có CSDL (vd dữ liệu mẫu cũ), CSDL đó bị XÓA rồi nạp lại sau khi xác nhận.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));

// Báo lỗi rồi dừng / in một dòng kiểm tra đạt
$fail = function (string $msg): never {
    fwrite(STDERR, "\n[LỖI] $msg\n");
    exit(1);
};
$ok = fn(string $msg) => print("  [OK] $msg\n");

echo "=== Cài đặt dữ liệu Song Ka Edu ===\n\n";

// 1. Môi trường PHP
if (PHP_VERSION_ID < 80100) $fail('Cần PHP 8.1 trở lên (máy này: PHP ' . PHP_VERSION . '). Hãy cài XAMPP bản mới.');
$ok('PHP ' . PHP_VERSION);
foreach (['pdo_mysql' => 'extension=pdo_mysql', 'mbstring' => 'extension=mbstring', 'zlib' => null, 'simplexml' => null] as $ext => $ini) {
    if (!extension_loaded($ext)) $fail("PHP thiếu tiện ích $ext." . ($ini ? " Mở C:\\xampp\\php\\php.ini, bỏ dấu ; trước dòng $ini rồi khởi động lại Apache." : ''));
}
$ok('Tiện ích PHP đủ (pdo_mysql, mbstring, zlib, simplexml)' . (extension_loaded('zip') ? '' : ' · không có zip: dùng bộ nén dựng sẵn'));

require APP_ROOT . '/config/config.php';
date_default_timezone_set(APP_TZ);
require APP_ROOT . '/includes/db.php';
if (!is_file(SNAPSHOT_FILE)) $fail('Không tìm thấy database/du_lieu.sql (bản dữ liệu đóng gói).');
$ok('Bản dữ liệu: database/du_lieu.sql (' . number_format(filesize(SNAPSHOT_FILE) / 1024, 0, ',', '.') . ' KB, tạo lúc ' . date('H:i d/m/Y', filemtime(SNAPSHOT_FILE)) . ')');

// 2. MySQL
try {
    $pdo = db_connect(false);
} catch (PDOException $e) {
    $fail('Không kết nối được MySQL tại ' . DB_HOST . ':' . DB_PORT . ' bằng tài khoản ' . DB_USER . ".\n"
        . "  - Bật MySQL trong XAMPP Control Panel.\n"
        . "  - Nếu MySQL có mật khẩu hoặc cổng khác, sửa DB_USER / DB_PASS / DB_PORT trong config/config.php.\n"
        . '  Chi tiết: ' . $e->getMessage());
}
$ok('MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn());

// 3. CSDL hiện có
$exists = (bool)$pdo->query("SHOW DATABASES LIKE '" . DB_NAME . "'")->fetchColumn();
$tables = $exists ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . DB_NAME . "'")->fetchColumn() : 0;
if ($tables > 0) {
    $acc = '?';
    try { $acc = $pdo->query('SELECT COUNT(*) FROM `' . DB_NAME . '`.tai_khoan')->fetchColumn(); } catch (PDOException) {}
    echo "\nMáy này ĐÃ CÓ cơ sở dữ liệu " . DB_NAME . " ($tables bảng, $acc tài khoản).\n"
        . "Tiếp tục sẽ XÓA toàn bộ dữ liệu đó và nạp lại từ database/du_lieu.sql.\n";
    // Hỏi xác nhận trước khi xóa (bỏ qua khi chạy kèm --yes)
    if (!in_array('--yes', $argv, true)) {
        echo 'Gõ CO rồi Enter để tiếp tục (Enter để hủy): ';
        $ans = mb_strtoupper(trim(str_replace("\u{FEFF}", '', (string)fgets(STDIN))));
        if (!in_array($ans, ['CO', 'CÓ', 'Y', 'YES'], true)) { echo "Đã hủy, không thay đổi gì.\n"; exit(0); }
    }
    $pdo->exec('DROP DATABASE `' . DB_NAME . '`');
}

// 4. Nạp dữ liệu
echo "\nĐang nạp dữ liệu...\n";
$t = microtime(true);
$pdo = db_install();
// Đếm số dòng của một bảng để báo kết quả
$n = fn(string $tb) => $pdo->query("SELECT COUNT(*) FROM $tb")->fetchColumn();
$ok('Đã nạp xong trong ' . number_format(microtime(true) - $t, 1, ',', '.') . ' giây: '
    . $n('tai_khoan') . ' tài khoản, ' . $n('lop_hoc') . ' lớp, ' . $n('buoi_hoc') . ' buổi học, ' . $n('bai_nop') . ' bài nộp');

echo "\nXong. Bật Apache rồi mở trình duyệt: http://localhost/" . rawurlencode(basename(APP_ROOT)) . "/\n"
    . "(nếu thư mục dự án nằm trong htdocs; tài khoản thử xem database/tai_khoan_thu.txt)\n";
