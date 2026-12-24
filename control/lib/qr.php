<?php
// Tạo mã QR (kiểu byte, mức sửa lỗi M, cỡ 1–10) bằng PHP thuần.

// cỡ => [số byte sửa lỗi mỗi khối, số khối nhóm 1, byte dữ liệu, số khối nhóm 2, byte dữ liệu, tâm ô căn chỉnh]
const QR_VER = [
    1 => [10, 1, 16, 0, 0, []],            2 => [16, 1, 28, 0, 0, [6, 18]],      3 => [26, 1, 44, 0, 0, [6, 22]],
    4 => [18, 2, 32, 0, 0, [6, 26]],       5 => [24, 2, 43, 0, 0, [6, 30]],      6 => [16, 4, 27, 0, 0, [6, 34]],
    7 => [18, 4, 31, 0, 0, [6, 22, 38]],   8 => [22, 2, 38, 2, 39, [6, 24, 42]], 9 => [22, 3, 36, 2, 37, [6, 26, 46]],
    10 => [26, 4, 43, 1, 44, [6, 28, 50]],
];

function qr_mul(int $a, int $b): int
{
    for ($r = 0; $b; $b >>= 1) { if ($b & 1) $r ^= $a; $a <<= 1; if ($a & 256) $a ^= 0x11D; }
    return $r;
}

/** Byte sửa lỗi Reed–Solomon. */
function qr_ec(array $data, int $n): array
{
    // Đa thức sinh (x - 1)(x - 2)…(x - 2^(n-1)), hệ số bậc cao trước
    $g = [1]; $x = 1;
    for ($i = 0; $i < $n; $i++) {
        $h = array_fill(0, count($g) + 1, 0);
        foreach ($g as $k => $c) { $h[$k] ^= $c; $h[$k + 1] ^= qr_mul($c, $x); }
        $g = $h; $x = qr_mul($x, 2);
    }
    $r = array_fill(0, $n, 0);
    foreach ($data as $d) {
        $f = $d ^ array_shift($r); $r[] = 0;
        for ($i = 0; $i < $n; $i++) $r[$i] ^= qr_mul($g[$i + 1], $f);
    }
    return $r;
}

/** Ma trận 0/1 của mã QR. */
function qr_matrix(string $text): array
{
    $len = strlen($text); $ver = 0;
    foreach (QR_VER as $v => [$ec, $b1, $d1, $b2, $d2]) if ($len + ($v < 10 ? 2 : 3) <= $b1 * $d1 + $b2 * $d2) { $ver = $v; break; }
    if (!$ver) throw new LengthException('Nội dung quá dài cho mã QR.');
    [$ec, $b1, $d1, $b2, $d2, $al] = QR_VER[$ver];
    $cap = $b1 * $d1 + $b2 * $d2;

    // Dữ liệu: kiểu byte, độ dài, nội dung, kết thúc, byte đệm
    $bits = '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    foreach (str_split($text) as $c) $bits .= sprintf('%08b', ord($c));
    $bits .= str_repeat('0', min(4, $cap * 8 - strlen($bits)));
    $bits = str_pad($bits, (int)ceil(strlen($bits) / 8) * 8, '0');
    $data = array_map('bindec', str_split($bits, 8));
    for ($i = 0; count($data) < $cap; $i++) $data[] = $i % 2 ? 0x11 : 0xEC;

    // Chia khối, tính sửa lỗi, đan xen
    $blocks = []; $p = 0;
    for ($i = 0; $i < $b1 + $b2; $i++) { $n = $i < $b1 ? $d1 : $d2; $blocks[] = array_slice($data, $p, $n); $p += $n; }
    $ecs = array_map(fn($b) => qr_ec($b, $ec), $blocks);
    $out = [];
    for ($i = 0; $i < max($d1, $d2); $i++) foreach ($blocks as $b) if (isset($b[$i])) $out[] = $b[$i];
    for ($i = 0; $i < $ec; $i++) foreach ($ecs as $b) $out[] = $b[$i];
    $stream = implode('', array_map(fn($x) => sprintf('%08b', $x), $out));

    // Ô cố định: định vị, căn chỉnh, đường nhịp; -1 = chỗ dành cho thông tin định dạng, null = chỗ đặt dữ liệu
    $n = 17 + 4 * $ver;
    $m = array_fill(0, $n, array_fill(0, $n, null));
    foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$r0, $c0]) {
        for ($r = -1; $r < 8; $r++) for ($c = -1; $c < 8; $c++) {
            if (!isset($m[$r0 + $r]) || $c0 + $c < 0 || $c0 + $c >= $n) continue;
            $d = max(abs($r - 3), abs($c - 3));
            $m[$r0 + $r][$c0 + $c] = $d === 3 || $d < 2 ? 1 : 0;
        }
    }
    foreach ($al as $a) foreach ($al as $b) {
        if ($m[$a][$b] !== null) continue;
        for ($r = -2; $r < 3; $r++) for ($c = -2; $c < 3; $c++) $m[$a + $r][$b + $c] = max(abs($r), abs($c)) === 1 ? 0 : 1;
    }
    for ($i = 8; $i < $n - 8; $i++) { $m[6][$i] ??= ($i + 1) % 2; $m[$i][6] ??= ($i + 1) % 2; }
    for ($i = 0; $i < 9; $i++) { $m[8][$i] ??= -1; $m[$i][8] ??= -1; }
    for ($i = 1; $i <= 8; $i++) { $m[8][$n - $i] ??= -1; $m[$n - $i][8] ??= -1; }
    $m[$n - 8][8] = 1;
    if ($ver >= 7) {
        $x = $ver << 12;
        for ($i = 17; $i >= 12; $i--) if ($x >> $i & 1) $x ^= 0x1F25 << ($i - 12);
        $x |= $ver << 12;
        for ($i = 0; $i < 18; $i++) { $b = $x >> $i & 1; $m[intdiv($i, 3)][$n - 11 + $i % 3] = $b; $m[$n - 11 + $i % 3][intdiv($i, 3)] = $b; }
    }

    // Đặt dữ liệu theo đường zíc zắc từ góc dưới phải
    $free = []; $up = true;
    for ($c = $n - 1; $c > 0; $c -= 2) {
        if ($c === 6) $c--;
        for ($i = 0; $i < $n; $i++) { $r = $up ? $n - 1 - $i : $i; foreach ([$c, $c - 1] as $cc) if ($m[$r][$cc] === null) $free[] = [$r, $cc]; }
        $up = !$up;
    }
    $masks = [
        fn($r, $c) => ($r + $c) % 2, fn($r, $c) => $r % 2, fn($r, $c) => $c % 3, fn($r, $c) => ($r + $c) % 3,
        fn($r, $c) => (intdiv($r, 2) + intdiv($c, 3)) % 2, fn($r, $c) => $r * $c % 2 + $r * $c % 3,
        fn($r, $c) => ($r * $c % 2 + $r * $c % 3) % 2, fn($r, $c) => (($r + $c) % 2 + $r * $c % 3) % 2,
    ];
    $best = null; $min = PHP_INT_MAX;
    foreach ($masks as $k => $fn) {
        $t = $m;
        foreach ($free as $i => [$r, $c]) $t[$r][$c] = (int)($stream[$i] ?? 0) ^ (int)($fn($r, $c) === 0);
        // Thông tin định dạng: mức M (00) + số mặt nạ, mã BCH
        $f = $k << 10;
        for ($i = 14; $i >= 10; $i--) if ($f >> $i & 1) $f ^= 0x537 << ($i - 10);
        $f = ($f | $k << 10) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $b = $f >> $i & 1;
            $t[$i < 6 ? $i : ($i < 8 ? $i + 1 : $n - 15 + $i)][8] = $b;
            $t[8][$i < 8 ? $n - 1 - $i : ($i < 9 ? 7 : 14 - $i)] = $b;
        }
        if (($s = qr_penalty($t, $n)) < $min) { $min = $s; $best = $t; }
    }
    return $best;
}

/** Điểm phạt để chọn mặt nạ dễ quét nhất. */
function qr_penalty(array $t, int $n): int
{
    $s = 0; $dark = 0;
    $lines = array_map(fn($r) => implode('', $r), $t);
    for ($c = 0; $c < $n; $c++) $lines[] = implode('', array_column($t, $c));
    foreach ($lines as $l) {
        preg_match_all('/0{5,}|1{5,}/', $l, $x);
        foreach ($x[0] as $run) $s += strlen($run) - 2;
        $s += 40 * (preg_match_all('/(?=10111010000)/', $l) + preg_match_all('/(?=00001011101)/', $l));
    }
    for ($r = 0; $r < $n; $r++) for ($c = 0; $c < $n; $c++) {
        $dark += $t[$r][$c];
        if ($r && $c && $t[$r][$c] === $t[$r - 1][$c] && $t[$r][$c] === $t[$r][$c - 1] && $t[$r][$c] === $t[$r - 1][$c - 1]) $s += 3;
    }
    return $s + 10 * (int)floor(abs($dark * 100 / ($n * $n) - 50) / 5);
}

/** Ảnh SVG (nền trắng, viền 4 ô theo chuẩn). */
function qr_svg(string $text, string $label = 'Mã QR chuyển khoản'): string
{
    $m = qr_matrix($text); $n = count($m); $d = '';
    foreach ($m as $r => $row) foreach ($row as $c => $v) if ($v) $d .= 'M' . ($c + 4) . ' ' . ($r + 4) . 'h1v1h-1z';
    $w = $n + 8;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . "$w $w" . '" width="240" height="240" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        . '" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h' . $w . 'v' . $w . 'H0z"/><path fill="#000" d="' . $d . '"/></svg>';
}
