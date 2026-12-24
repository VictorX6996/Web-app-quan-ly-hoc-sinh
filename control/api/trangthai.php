<?php
require __DIR__ . '/_api.php';
[$k] = api_begin('GET');
$muc = [];
foreach (MUC_COT as $loai => $cot) {
    $p = prices($loai); $cur = $p[$k[$cot]] ?? null;
    $pub = fn($m) => ['ma' => $m['ma'], 'ten' => $m['ten'], 'mo_ta' => spec_text($m), 'gia_thang' => $m['gia_thang']];
    $len = [];
    foreach ($p as $m) try { $len[] = $pub($m) + ['tra_ngay' => upgrade_quote($k, $loai, $m['ma'])[0]]; } catch (DomainException) {}
    $muc[$loai] = ['ten' => MUC_TEN[$loai], 'hien_tai' => $cur ? $pub($cur) : null, 'cao_hon' => $len];
}
api_out(200, [
    'khach' => ['ma' => $k['ma'], 'ten' => $k['ten'], 'trang_thai' => $k['trang_thai'], 'ky_tu' => $k['ky_tu'], 'ky_den' => $k['ky_den'], 'phien_ban' => $k['phien_ban']],
    'gia_thang' => tenant_price($k), 'muc' => $muc, 'su_dung' => tenant_usage($k),
    'hoa_don' => array_map('invoice_public', q_all('SELECT * FROM hoa_don WHERE khach_id = ? ORDER BY id DESC LIMIT 12', [$k['id']])),
    'ngan_hang' => ['stk' => NGAN_HANG_STK, 'ten' => NGAN_HANG_TEN],
]);
