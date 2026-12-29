<?php
// Thanh mức sử dụng, dùng chung cho trang Gói dịch vụ của khách và web quản trị.
const USAGE_ITEMS = ['vm_cpu' => 'CPU máy web', 'vm_ram' => 'RAM máy web', 'vm_dia' => 'Ổ đĩa máy web', 'db_cpu' => 'CPU database', 'db_ram' => 'RAM database', 'db_luu_tru' => 'Dung lượng database'];

/** Một dòng: tên, thanh, phần trăm. Từ 80% trở lên có chữ cảnh báo (không chỉ dựa vào màu). */
function usage_bar(string $label, ?float $pct): string
{
    if ($pct === null) return '<div class="ub"><span>' . e($label) . '</span><span class="ub-t"></span><span class="note">chưa có số liệu</span></div>';
    $p = max(0, min(100, $pct)); $cls = $p >= 90 ? ' r' : ($p >= 80 ? ' y' : '');
    return '<div class="ub"><span>' . e($label) . '</span><span class="ub-t"><i class="' . trim($cls) . '" style="width:' . $p . '%"></i></span><b>'
        . e(number_format($pct, 1, ',', '.')) . '%' . ($p >= 80 ? ' · sắp đầy' : '') . '</b></div>';
}

function usage_panel(array $u, bool $ghiChu = true): string
{
    $h = '';
    foreach (USAGE_ITEMS as $k => $t) $h .= usage_bar($t, isset($u[$k]) ? (float)$u[$k] : null);
    if ($u['luc'] ?? null) return $h . '<p class="note">Đo lúc ' . e(date('H:i d/m/Y', strtotime($u['luc']))) . '</p>';
    return $ghiChu ? $h . '<p class="note">Số liệu được cập nhật 5 phút một lần.</p>' : $h;
}
