<?php
// Thay đổi cấu trúc CSDL theo phiên bản: mỗi tệp database/migrations/NNN_ten.sql chạy đúng một lần trên mỗi khách.
// Quy ước: chỉ thêm tệp mới, không sửa tệp đã phát hành; dấu ; kết thúc câu lệnh nằm ở cuối dòng.

/** [số => tên tệp], tăng dần. */
function migration_files(): array
{
    $out = [];
    foreach (glob(MIGRATION_DIR . '/*.sql') ?: [] as $f) if (preg_match('/^(\d{3})_\w+\.sql$/', basename($f), $m)) $out[(int)$m[1]] = basename($f);
    ksort($out);
    return $out;
}
if (!defined('MIGRATION_DIR')) define('MIGRATION_DIR', APP_ROOT . '/database/migrations');

function migration_latest(): int
{
    return (int)(array_key_last(migration_files()) ?? 0);
}

/** Phiên bản cấu trúc hiện tại; 0 nếu chưa có bảng phiên bản. */
function schema_version(PDO $pdo): int
{
    if (!$pdo->query("SHOW TABLES LIKE 'phien_ban_csdl'")->fetchColumn()) return 0;
    return (int)$pdo->query('SELECT COALESCE(MAX(so), 0) FROM phien_ban_csdl')->fetchColumn();
}

/** Tách tệp SQL thành từng câu lệnh (bỏ dòng chú thích). */
function sql_statements(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', str_replace("\r", '', $sql));
    return array_values(array_filter(array_map('trim', preg_split('/;[ \t]*(?:--[^\n]*)?(?:\n|$)/', $sql))));
}

/**
 * Chạy các tệp còn thiếu, trả về tên các tệp vừa chạy. $baseTable: bảng cho biết CSDL đã có cấu trúc gốc
 * (cài từ trước khi có migration) – khi đó 001 chỉ được ghi nhận, không chạy.
 */
function migrate(PDO $pdo, string $baseTable = 'tai_khoan'): array
{
    set_time_limit(600);
    // Khóa để hai tiến trình không cùng đổi cấu trúc
    $lock = 'songka_migrate_' . $pdo->query('SELECT MD5(DATABASE())')->fetchColumn();
    if ((int)$pdo->query("SELECT GET_LOCK('$lock', 60)")->fetchColumn() !== 1) throw new RuntimeException('Đang có tiến trình khác cập nhật cấu trúc dữ liệu.');
    $ran = [];
    try {
        $legacy = (bool)$pdo->query("SHOW TABLES LIKE '$baseTable'")->fetchColumn();
        $pdo->exec('CREATE TABLE IF NOT EXISTS phien_ban_csdl (so INT NOT NULL PRIMARY KEY, ten VARCHAR(100) NOT NULL, chay_luc DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $done = $pdo->query('SELECT so FROM phien_ban_csdl')->fetchAll(PDO::FETCH_COLUMN);
        $save = $pdo->prepare('INSERT INTO phien_ban_csdl (so, ten) VALUES (?, ?)');
        foreach (migration_files() as $so => $ten) {
            if (in_array($so, array_map('intval', $done), true)) continue;
            if (!($so === 1 && $legacy)) {
                foreach (sql_statements((string)file_get_contents(MIGRATION_DIR . "/$ten")) as $sql) $pdo->exec($sql);
                $ran[] = $ten;
            }
            $save->execute([$so, $ten]);
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('$lock')")->fetchAll();
    }
    return $ran;
}
