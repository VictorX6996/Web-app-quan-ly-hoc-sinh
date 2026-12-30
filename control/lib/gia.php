<?php
// Bảng giá và cách tính tiền.
const MUC_COT = ['vm' => 'vm_ma', 'db' => 'db_ma', 'luu_tru' => 'luu_tru_ma'];
const MUC_TEN = ['vm' => 'Cấu hình máy chủ', 'db' => 'Máy chủ database', 'luu_tru' => 'Dung lượng database'];
const KY_NGAY = 30;      // một kỳ thanh toán

// Gói chọn sẵn cho khách mới: mỗi gói gồm đủ ba tài nguyên, giá bằng tổng các mức trong Bảng giá.
const GOI = [
    'co_ban'     => ['ten' => 'Cơ bản',     'mo_ta' => 'Trung tâm nhỏ, ít lớp',          'vm' => 'Standard_B2ats_v2', 'db' => 'Standard_B1ms', 'luu_tru' => 'gb20'],
    'tieu_chuan' => ['ten' => 'Tiêu chuẩn', 'mo_ta' => 'Trung tâm vừa, nhiều lớp',       'vm' => 'Standard_B2als_v2', 'db' => 'Standard_B2s',  'luu_tru' => 'gb32'],
    'cao_cap'    => ['ten' => 'Cao cấp',    'mo_ta' => 'Trung tâm lớn, nhiều người dùng', 'vm' => 'Standard_B4as_v2',  'db' => 'Standard_B2ms', 'luu_tru' => 'gb64'],
];

/** Các gói đang bán được: đủ ba mức đang bán, kèm giá tháng và thông số từng mức. */
function packages(): array
{
    $p = []; foreach (MUC_COT as $loai => $_) $p[$loai] = prices($loai);
    $out = [];
    foreach (GOI as $ma => $g) {
        $muc = [];
        foreach (MUC_COT as $loai => $_) if (!empty($p[$loai][$g[$loai]]['dang_ban'])) $muc[$loai] = $p[$loai][$g[$loai]];
        if (count($muc) === 3) $out[$ma] = $g + ['muc' => $muc, 'gia_thang' => array_sum(array_column($muc, 'gia_thang'))];
    }
    return $out;
}

/** Cấu hình tự chọn: ba mức đang bán lấy theo mã trong $d, kèm giá tháng. null nếu thiếu hoặc có mức không bán. */
function custom_package(array $d): ?array
{
    $muc = [];
    foreach (MUC_COT as $loai => $_) {
        $m = prices($loai)[(string)($d[$loai] ?? '')] ?? null;
        if (!$m || !$m['dang_ban']) return null;
        $muc[$loai] = $m;
    }
    return ['muc' => $muc, 'gia_thang' => array_sum(array_column($muc, 'gia_thang'))];
}

/** Tên gói trùng với ba mức khách đang dùng, hoặc "Tùy chỉnh". */
function package_name(array $k): string
{
    foreach (GOI as $g) if ($g['vm'] === $k['vm_ma'] && $g['db'] === $k['db_ma'] && $g['luu_tru'] === $k['luu_tru_ma']) return $g['ten'];
    return 'Tùy chỉnh';
}

/** Mã khách dạng KH123456 hiện bằng chữ hoa (bên trong lưu chữ thường vì tên tài nguyên Azure yêu cầu vậy). */
function ma_hien(string $ma): string
{
    return preg_match('/^kh\d{6}$/', $ma) ? strtoupper($ma) : $ma;
}

/** [mã => mức] của một loại, thấp đến cao. */
function prices(string $loai): array
{
    $r = q_all('SELECT * FROM muc_gia WHERE loai = ? ORDER BY thu_tu', [$loai]);
    foreach ($r as &$x) $x['gia_thang'] = (int)$x['gia_thang'];
    return array_column($r, null, 'ma');
}

/** "2 vCPU · 4 GB RAM" hoặc "64 GB". */
function spec_text(array $m): string
{
    return $m['loai'] === 'luu_tru' ? "{$m['gb']} GB" : "{$m['vcpu']} vCPU · " . rtrim(rtrim(number_format((float)$m['ram_gb'], 1, ',', ''), '0'), ',') . ' GB RAM';
}

/** Tiền nâng cấp giữa kỳ: chênh lệch × số ngày còn lại / 30, làm tròn lên 1.000đ. */
function prorate(int $old, int $new, int $daysLeft): int
{
    return (int)(ceil(($new - $old) * $daysLeft / KY_NGAY / 1000) * 1000);
}

/** Giá tháng của gói khách đang dùng. */
function tenant_price(array $k): int
{
    $t = 0;
    foreach (MUC_COT as $loai => $cot) $t += prices($loai)[$k[$cot]]['gia_thang'] ?? 0;
    return $t;
}

function money(int $n): string
{
    return number_format($n, 0, ',', '.') . 'đ';
}
