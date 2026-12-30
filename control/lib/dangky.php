<?php
// Đăng ký thuê dịch vụ từ trang giới thiệu. Trang này công khai nên không tự tạo máy (tốn tiền Azure).
const DK_MOI_GIO = 5;       // số đăng ký tối đa từ một địa chỉ trong một giờ
const DK_CHO_TOI_DA = 200;  // số đăng ký đang chờ tối đa, chống gửi rác làm đầy database

/** Tên tiếng Việt của khu vực Azure. */
function region_text(string $r): string
{
    return ['eastasia' => 'Hồng Kông', 'indonesiacentral' => 'Indonesia', 'malaysiawest' => 'Malaysia', 'uaenorth' => 'UAE'][$r] ?? $r;
}

/** Ghi một đăng ký mới, trả về mã. Ném DomainException khi dữ liệu sai hoặc gửi quá nhiều. */
function registration_create(array $d, string $ip): int
{
    $ten = trim((string)($d['ten'] ?? '')); $dt = trim((string)($d['dien_thoai'] ?? '')); $email = trim((string)($d['email'] ?? ''));
    // Cùng quy tắc tên với tenant_create để duyệt đăng ký không bị từ chối
    if ($ten === '' || mb_strlen($ten) > 100 || preg_match('/[\x00-\x1F"\'\\\\$`]/u', $ten)) throw new DomainException('Tên trung tâm từ 1 đến 100 ký tự, không dùng dấu nháy, \\ hoặc $.');
    if (!preg_match('/^\+?[0-9][0-9 .]{7,17}$/', $dt)) throw new DomainException('Số điện thoại chưa đúng.');
    if ($email !== '' && (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new DomainException('Email không hợp lệ.');
    if (!in_array($d['khu_vuc'] ?? '', regions(), true)) throw new DomainException('Khu vực không nằm trong danh sách được phép.');
    $goi = (string)($d['goi'] ?? ''); $muc = [null, null, null];
    if ($goi === 'tuy_chinh') {
        if (!custom_package($d)) throw new DomainException('Cấu hình không hợp lệ.');
        $muc = [$d['vm'], $d['db'], $d['luu_tru']];
    } elseif (!isset(packages()[$goi])) throw new DomainException('Gói không hợp lệ.');
    if ((int)q_val('SELECT COUNT(*) FROM dang_ky WHERE ip = ? AND tao_luc > NOW() - INTERVAL 1 HOUR', [$ip]) >= DK_MOI_GIO
        || (int)q_val("SELECT COUNT(*) FROM dang_ky WHERE trang_thai = 'moi'") >= DK_CHO_TOI_DA) throw new DomainException('Đang có quá nhiều đăng ký. Vui lòng thử lại sau.');
    q('INSERT INTO dang_ky (ten, dien_thoai, email, khu_vuc, goi, vm_ma, db_ma, luu_tru_ma, ip) VALUES (?,?,?,?,?,?,?,?,?)',
        [$ten, $dt, $email ?: null, $d['khu_vuc'], $goi, ...$muc, mb_substr($ip, 0, 45)]);
    return (int)db()->lastInsertId();
}

function registration_get(int $id): ?array
{
    return q_one('SELECT * FROM dang_ky WHERE id = ?', [$id]) ?: null;
}

/** Đóng một đăng ký đang chờ: đã tạo khách, hoặc bỏ qua. */
function registration_done(int $id, string $trangThai = 'da_tao'): bool
{
    return q("UPDATE dang_ky SET trang_thai = ? WHERE id = ? AND trang_thai = 'moi'", [$trangThai, $id])->rowCount() > 0;
}
