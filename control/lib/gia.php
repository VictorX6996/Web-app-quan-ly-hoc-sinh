<?php
// Bảng giá và cách tính tiền.
const MUC_COT = ['vm' => 'vm_ma', 'db' => 'db_ma', 'luu_tru' => 'luu_tru_ma'];
const MUC_TEN = ['vm' => 'Máy chủ web', 'db' => 'Máy chủ database', 'luu_tru' => 'Dung lượng database'];
const KY_NGAY = 30;      // một kỳ thanh toán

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
