<?php
// Khách thuê: tạo, đọc, xác thực token, nhận nhịp tim.

/** Khu vực được phép: KHU_VUC=eastasia,malaysiawest... trong tệp môi trường. */
function regions(): array
{
    return array_values(array_filter(array_map('trim', explode(',', env('KHU_VUC', 'eastasia,indonesiacentral,malaysiawest,uaenorth')))));
}

function tenant_get(int $id): ?array
{
    $k = q_one('SELECT * FROM khach WHERE id = ?', [$id]);
    if ($k) $k['id'] = (int)$k['id'];
    return $k;
}

/** Mã ngẫu nhiên chưa dùng: kh + 6 chữ số. */
function tenant_new_code(): string
{
    do $ma = sprintf('kh%06d', random_int(0, 999999)); while (q_val('SELECT 1 FROM khach WHERE ma = ?', [$ma]));
    return $ma;
}

/** Ghi khách mới (chưa tạo máy). Trả về [khách, token gốc] – token chỉ có ở đây, CSDL chỉ giữ bản băm. */
function tenant_create(array $d): array
{
    $ma = strtolower(trim((string)($d['ma'] ?? ''))) ?: tenant_new_code(); $ten = trim((string)($d['ten'] ?? ''));
    if (!preg_match('/^[a-z][a-z0-9]{1,19}$/', $ma)) throw new DomainException('Mã khách gồm 2–20 chữ thường và số, bắt đầu bằng chữ.');
    // Tên được ghi vào tệp cấu hình trên máy khách: không cho ký tự điều khiển, dấu nháy, $
    if ($ten === '' || mb_strlen($ten) > 100 || preg_match('/[\x00-\x1F"\'\\\\$`]/u', $ten)) throw new DomainException('Tên khách từ 1 đến 100 ký tự, không dùng dấu nháy, \\ hoặc $.');
    $email = trim((string)($d['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new DomainException('Email không hợp lệ.');
    if (!in_array($d['khu_vuc'] ?? '', regions(), true)) throw new DomainException('Khu vực không nằm trong danh sách được phép.');
    if (q_val('SELECT 1 FROM khach WHERE ma = ?', [$ma])) throw new DomainException("Mã khách $ma đã có.");
    if (!in_array($goi = (string)($d['goi'] ?? ''), ['', 'tuy_chinh'], true)) { // tùy chỉnh: lấy ba mức gửi kèm
        $g = packages()[$goi] ?? throw new DomainException('Gói không hợp lệ.');
        foreach (MUC_COT as $loai => $_) $d[$loai] = $g[$loai];
    }
    $muc = [];
    foreach (['vm' => 'Standard_B2ats_v2', 'db' => 'Standard_B1ms', 'luu_tru' => 'gb20'] as $loai => $mac) {
        $muc[$loai] = ($d[$loai] ?? '') ?: $mac;
        if (!isset(prices($loai)[$muc[$loai]])) throw new DomainException('Mức ' . MUC_TEN[$loai] . ' không có trong bảng giá.');
    }
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO khach (ma, ten, email, khu_vuc, vm_ma, db_ma, luu_tru_ma, token_bam, ky_tu, ky_den) VALUES (?,?,?,?,?,?,?,?, CURDATE(), CURDATE() + INTERVAL ' . KY_NGAY . ' DAY)',
        [$ma, $ten, $email ?: null, $d['khu_vuc'], $muc['vm'], $muc['db'], $muc['luu_tru'], hash('sha256', $token)]);
    return [tenant_get((int)db()->lastInsertId()), $token];
}

/** Khách theo token gửi kèm yêu cầu API, null nếu sai. */
function tenant_by_token(string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return null;
    $h = hash('sha256', $token);
    $k = q_one('SELECT * FROM khach WHERE token_bam = ?', [$h]);
    return $k && hash_equals($k['token_bam'], $h) ? ['id' => (int)$k['id']] + $k : null;
}

/** Nhịp tim từ máy khách: phiên bản, cấu trúc CSDL, dung lượng ổ đĩa. Nhịp đầu tiên nghĩa là khách đã chạy. */
function tenant_heartbeat(array $k, array $d): void
{
    $n = fn($x) => is_int($d[$x] ?? null) && $d[$x] >= 0 ? $d[$x] : null;
    $v = is_string($d['phien_ban'] ?? null) && preg_match('/^[\w.\-]{1,40}$/', $d['phien_ban']) ? $d['phien_ban'] : null;
    q("UPDATE khach SET nhip_cuoi = NOW(), phien_ban = COALESCE(?, phien_ban), csdl = COALESCE(?, csdl), dia_dung = ?, dia_tong = ?,
              trang_thai = IF(trang_thai IN ('dang_tao','loi'), 'hoat_dong', trang_thai) WHERE id = ?", [$v, $n('csdl'), $n('dia_dung'), $n('dia_tong'), $k['id']]);
}

/** Số liệu mới nhất của khách (kèm ổ đĩa web từ nhịp tim). */
function tenant_usage(array $k): array
{
    $s = q_one('SELECT * FROM so_lieu WHERE khach_id = ? ORDER BY luc DESC LIMIT 1', [$k['id']]) ?? [];
    $r = ['luc' => $s['luc'] ?? null];
    foreach (['vm_cpu', 'vm_ram', 'db_cpu', 'db_ram', 'db_luu_tru'] as $c) $r[$c] = isset($s[$c]) ? (float)$s[$c] : null;
    $r['vm_dia'] = $k['dia_tong'] ? round($k['dia_dung'] * 100 / $k['dia_tong'], 1) : null;
    return $r;
}

/** Ghi nhật ký quản trị. */
function audit(string $hanhDong, ?string $doiTuong = null, ?string $chiTiet = null, ?int $by = null): void
{
    q('INSERT INTO nhat_ky (quan_tri_id, hanh_dong, doi_tuong, chi_tiet, ip) VALUES (?,?,?,?,?)',
        [$by ?? ($_SESSION['qt'] ?? null), $hanhDong, $doiTuong, $chiTiet === null ? null : mb_substr($chiTiet, 0, 500), substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45)]);
}
