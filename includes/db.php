<?php
// Kết nối PDO dùng chung. Luôn dùng câu lệnh chuẩn bị (prepared statement).
// Mang dự án sang máy khác: nếu MySQL chưa có CSDL (hoặc CSDL còn trống), lần mở trang đầu tiên
// tự tạo CSDL và nạp bản dữ liệu đóng gói kèm dự án (database/du_lieu.sql).

/** Bản dữ liệu đóng gói kèm dự án (định dạng giống tệp sao lưu, mỗi câu lệnh một dòng). */
const SNAPSHOT_FILE = APP_ROOT . '/database/du_lieu.sql';

// Mở kết nối PDO tới MySQL ($withDb = false: chưa chọn CSDL, dùng khi tạo CSDL); dùng múi giờ +07:00
function db_connect(bool $withDb): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ($withDb ? ';dbname=' . DB_NAME : '') . ';charset=utf8mb4';
    $opt = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 10,
    ];
    // Azure MySQL bắt buộc TLS: kiểm tra chứng chỉ máy chủ bằng bộ CA của hệ điều hành
    if (DB_SSL_CA !== '') $opt[defined('Pdo\\Mysql::ATTR_SSL_CA') ? constant('Pdo\\Mysql::ATTR_SSL_CA') : PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $opt);
    $pdo->exec("SET time_zone = '+07:00'");
    // Cùng chế độ SQL và cách so sánh chữ với XAMPP, để MySQL 8 (Azure) cho kết quả giống MariaDB
    if (SAAS_MODE) $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, SESSION sql_mode = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

// Dừng trang với thông báo lỗi CSDL (kèm chi tiết khi bật APP_DEBUG)
function db_fail(string $msg, ?Throwable $e = null): never
{
    // Dòng lệnh: phải thoát khác 0 để script cập nhật biết là hỏng
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $msg . ($e ? ' ' . $e->getMessage() : '') . "\n"); exit(1); }
    http_response_code(500);
    exit($msg . ($e && APP_DEBUG ? '<br><small>' . htmlspecialchars($e->getMessage()) . '</small>' : ''));
}

/**
 * Cài dữ liệu lần đầu: tạo CSDL nếu chưa có rồi nạp database/du_lieu.sql.
 * Có khóa (GET_LOCK) để hai yêu cầu cùng lúc không nạp hai lần.
 */
function db_install(): PDO
{
    // Không có bản dữ liệu đóng gói thì không tự cài được
    if (!is_file(SNAPSHOT_FILE)) {
        db_fail('Chưa có cơ sở dữ liệu ' . DB_NAME . ' và không tìm thấy database/du_lieu.sql để tự cài. '
            . 'Hãy import database/schema.sql trong phpMyAdmin.');
    }
    set_time_limit(600);
    // Tạo CSDL nếu chưa có rồi giữ khóa cài đặt
    $pdo = db_connect(false);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');
    $pdo->query("SELECT GET_LOCK('songka_install', 120)")->fetchColumn();
    try {
        if (!$pdo->query("SHOW TABLES LIKE 'tai_khoan'")->fetchColumn()) {      // yêu cầu khác chưa cài xong trước đó
            // Đọc từng dòng: dòng "-- TEP" là tệp đính kèm, dòng khác là một câu lệnh SQL
            $fh = fopen(SNAPSHOT_FILE, 'rb');
            try {
                while (($line = fgets($fh)) !== false) {
                    $line = rtrim($line, "\r\n");
                    if (str_starts_with($line, '-- TEP ')) {
                        // Tệp bài nộp / bài giảng: chỉ ghi lại tệp còn thiếu trong uploads/
                        [, , $base, $data] = explode(' ', $line, 4) + [null, null, '', ''];
                        $dest = UPLOAD_DIR . '/' . $base;
                        if (preg_match('/^[0-9a-f]{32}\.(pdf|docx?|pptx?)$/', $base) && !is_file($dest) && ($bin = base64_decode($data, true)) !== false) {
                            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0775, true);
                            file_put_contents($dest, $bin);
                        }
                        continue;
                    }
                    if ($line === '' || str_starts_with($line, '--')) continue;
                    $pdo->exec($line);
                }
            } finally {
                fclose($fh);
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    } catch (PDOException $e) {
        db_fail('Tự cài dữ liệu từ database/du_lieu.sql không thành công.', $e);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('songka_install')");
    }
    return $pdo;
}

// Kết nối CSDL dùng chung cho cả yêu cầu (mở một lần); chưa có CSDL thì tự cài
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = db_connect(true);
            // SaaS: cấu trúc do database/migrate.php tạo; không bao giờ nạp dữ liệu đóng gói của Song Ka
            if (SAAS_MODE) return $pdo;
            // CSDL đã tạo nhưng còn trống (vd tạo tay trong phpMyAdmin) -> nạp dữ liệu đóng gói
            if (!$pdo->query("SHOW TABLES LIKE 'tai_khoan'")->fetchColumn()) $pdo = db_install();
        } catch (PDOException $e) {
            if (SAAS_MODE) db_fail('Hệ thống tạm thời không kết nối được dữ liệu. Vui lòng thử lại sau ít phút.', $e);
            if ((int)$e->getCode() === 1049 || str_contains($e->getMessage(), 'Unknown database')) $pdo = db_install();
            else db_fail('Không kết nối được cơ sở dữ liệu. Kiểm tra MySQL trong XAMPP đã bật.', $e);
        }
    }
    return $pdo;
}

/** Chạy câu lệnh có tham số, trả về PDOStatement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// Lấy tất cả các dòng kết quả
function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

// Lấy dòng đầu tiên, không có thì null
function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

// Lấy giá trị cột đầu của dòng đầu, không có thì null
function q_val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}
