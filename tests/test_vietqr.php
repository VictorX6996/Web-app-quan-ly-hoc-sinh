<?php
require __DIR__ . '/control_lib.php';
control_boot('qr');
/** Giải mã ma trận QR mức M: kiểm tra thông tin định dạng, hội chứng Reed–Solomon = 0, đọc lại chữ. */
function qr_read(array $m): string
{
    $n = count($m); $v = ($n - 17) / 4;
    $fmt = 0; foreach ([[8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],[7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]] as [$r, $c]) $fmt = $fmt << 1 | $m[$r][$c];
    $fmt ^= 0x5412; $x = $fmt; for ($i = 14; $i >= 10; $i--) if ($x >> $i & 1) $x ^= 0x537 << ($i - 10);
    eq(0, $x, 'BCH định dạng'); eq(0, $fmt >> 13, 'mức M'); $mask = $fmt >> 10 & 7;
    $al = [1 => [], [6,18], [6,22], [6,26], [6,30], [6,34], [6,22,38], [6,24,42], [6,26,46], [6,28,50]][$v];
    $fn = function ($r, $c) use ($n, $v, $al) {
        if (($r < 9 && $c < 9) || ($r < 9 && $c >= $n - 8) || ($r >= $n - 8 && $c < 9) || $r === 6 || $c === 6) return true;
        if ($v >= 7 && (($r < 6 && $c >= $n - 11) || ($c < 6 && $r >= $n - 11))) return true;
        foreach ($al as $a) foreach ($al as $b) { if (($a === 6 && $b === 6) || ($a === 6 && $b === $n - 7) || ($a === $n - 7 && $b === 6)) continue; if (abs($r - $a) < 3 && abs($c - $b) < 3) return true; }
        return false;
    };
    $mk = [fn($r, $c) => ($r + $c) % 2, fn($r, $c) => $r % 2, fn($r, $c) => $c % 3, fn($r, $c) => ($r + $c) % 3, fn($r, $c) => (intdiv($r, 2) + intdiv($c, 3)) % 2,
        fn($r, $c) => $r * $c % 2 + $r * $c % 3, fn($r, $c) => ($r * $c % 2 + $r * $c % 3) % 2, fn($r, $c) => (($r + $c) % 2 + $r * $c % 3) % 2][$mask];
    $bits = ''; $up = true;
    for ($c = $n - 1; $c > 0; $c -= 2) { if ($c === 6) $c--; for ($i = 0; $i < $n; $i++) { $r = $up ? $n - 1 - $i : $i; foreach ([$c, $c - 1] as $cc) if (!$fn($r, $cc)) $bits .= $m[$r][$cc] ^ (int)($mk($r, $cc) === 0); } $up = !$up; }
    $cw = array_map('bindec', array_slice(str_split($bits, 8), 0, intdiv(strlen($bits), 8)));
    [$ec, $b1, $d1, $b2, $d2] = [1 => [10,1,16,0,0], [16,1,28,0,0], [26,1,44,0,0], [18,2,32,0,0], [24,2,43,0,0], [16,4,27,0,0], [18,4,31,0,0], [22,2,38,2,39], [22,3,36,2,37], [26,4,43,1,44]][$v];
    $sz = [...array_fill(0, $b1, $d1), ...($b2 ? array_fill(0, $b2, $d2) : [])]; $bl = array_fill(0, count($sz), []); $p = 0;
    for ($i = 0; $i < max($sz); $i++) foreach ($sz as $k => $s) if ($i < $s) $bl[$k][] = $cw[$p++];
    $data = array_merge(...$bl);
    for ($i = 0; $i < $ec; $i++) foreach ($sz as $k => $_) $bl[$k][] = $cw[$p++];
    $mul = function ($a, $b) { $r = 0; while ($b) { if ($b & 1) $r ^= $a; $a <<= 1; if ($a & 256) $a ^= 0x11d; $b >>= 1; } return $r; };
    foreach ($bl as $blk) { $x = 1; for ($i = 0; $i < $ec; $i++) { $s = 0; foreach ($blk as $y) $s = $mul($s, $x) ^ $y; eq(0, $s, 'hội chứng RS'); $x = $mul($x, 2); } }
    $s = implode('', array_map(fn($x) => sprintf('%08b', $x), $data)); eq('0100', substr($s, 0, 4)); $lb = $v < 10 ? 8 : 16; $len = bindec(substr($s, 4, $lb));
    return implode('', array_map(fn($x) => chr(bindec($x)), str_split(substr($s, 4 + $lb, $len * 8), 8)));
}
return [
    'CRC16 đúng chuẩn' => fn() => eq('29B1', crc16('123456789')),
    'nội dung VietQR' => function () {
        $p = vietqr_payload('970436', '0123456789', 250000, 'SK000012');
        foreach (['000201', '010212', 'A000000727', '0006970436', '01100123456789', '0208QRIBFTTA', '5303704', '5406250000', '5802VN', '0808SK000012'] as $x) has($x, $p);
        eq(crc16(substr($p, 0, -4)), substr($p, -4)); eq('6304', substr($p, -8, 4));
        throws(DomainException::class, fn() => vietqr_payload('97', '1', 1000, 'x')); throws(DomainException::class, fn() => vietqr_payload('970436', '0123456789', 0, 'x'));
    },
    'mã QR đọc lại đúng ở mọi cỡ' => function () {
        eq('HELLO', qr_read(qr_matrix('HELLO')));
        foreach ([14, 15, 26, 40, 60, 84, 100, 120, 150, 180, 210] as $n) { $t = substr(str_repeat('Song Ka 0123456789 +/=', 12), 0, $n); eq($t, qr_read(qr_matrix($t)), "dài $n"); }
        $p = vietqr_payload('970436', '0123456789', 250000, 'SK000012'); eq($p, qr_read(qr_matrix($p)));
        $s = qr_svg($p); has('<svg', $s); has('role="img"', $s); throws(LengthException::class, fn() => qr_matrix(str_repeat('a', 300)));
    },
];
