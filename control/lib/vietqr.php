<?php
// Nội dung mã VietQR (chuẩn EMVCo / NAPAS 247). Tạo tại chỗ, không gọi dịch vụ ngoài.

/** CRC-16/CCITT-FALSE, 4 ký tự hex hoa. */
function crc16(string $s): string
{
    $c = 0xFFFF;
    foreach (str_split($s) as $ch) {
        $c ^= ord($ch) << 8;
        for ($i = 0; $i < 8; $i++) $c = ($c & 0x8000 ? $c << 1 ^ 0x1021 : $c << 1) & 0xFFFF;
    }
    return sprintf('%04X', $c);
}

function vietqr_payload(string $bin, string $stk, int $soTien, string $noiDung): string
{
    if (!preg_match('/^\d{6}$/', $bin) || !preg_match('/^[0-9A-Za-z]{4,19}$/', $stk)) throw new DomainException('Chưa cấu hình đúng tài khoản nhận tiền.');
    if ($soTien <= 0 || !preg_match('/^[0-9A-Za-z ]{1,25}$/', $noiDung)) throw new DomainException('Số tiền hoặc nội dung chuyển khoản không hợp lệ.');
    $f = fn(string $id, string $v): string => $id . sprintf('%02d', strlen($v)) . $v;
    $s = $f('00', '01') . $f('01', '12')
        . $f('38', $f('00', 'A000000727') . $f('01', $f('00', $bin) . $f('01', $stk)) . $f('02', 'QRIBFTTA'))
        . $f('53', '704') . $f('54', (string)$soTien) . $f('58', 'VN') . $f('62', $f('08', $noiDung)) . '6304';
    return $s . crc16($s);
}
