<?php
require __DIR__ . '/_api.php';
[$k] = api_begin('GET');
$muc = []; $dung = tenant_usage($k);
foreach (MUC_COT as $loai => $cot) {
    $p = prices($loai); $cur = $p[$k[$cot]] ?? null;
    $pub = fn($m) => ['ma' => $m['ma'], 'ten' => $m['ten'], 'mo_ta' => spec_text($m), 'gia_thang' => $m['gia_thang']];
    $len = [];
    foreach ($p as $m) try { $len[] = $pub($m) + ['tra_ngay' => upgrade_quote($k, $loai, $m['ma'])[0]]; } catch (DomainException) {}
    $xuong = [];
    if (in_array($loai, HA_CAP_LOAI, true)) foreach (downgrade_options($k, $loai) as $m)
        $xuong[] = $pub($m) + ['luu_y' => downgrade_warning($cur, $m, $dung[$loai . '_ram']), 'khong_vua' => downgrade_too_small($cur, $m, $dung[$loai . '_ram'])];
    $muc[$loai] = ['ten' => MUC_TEN[$loai], 'hien_tai' => $cur ? $pub($cur) : null, 'cao_hon' => $len, 'thap_hon' => $xuong];
}
api_out(200, [
    'khach' => ['ma' => $k['ma'], 'ten' => $k['ten'], 'trang_thai' => $k['trang_thai'], 'ky_tu' => $k['ky_tu'], 'ky_den' => $k['ky_den'], 'khoa_tu' => date('Y-m-d', strtotime($k['ky_den'] . ' +' . (AN_HAN_NGAY + 1) . ' days')),
        'xoa_sau' => $k['ngung_luc'] ? date('Y-m-d', strtotime($k['ngung_luc'] . ' +' . XOA_SAU_NGAY . ' days')) : null, 'phien_ban' => $k['phien_ban']],
    'gia_thang' => tenant_price($k), 'muc' => $muc, 'su_dung' => $dung, 'ha_cap' => downgrade_status($k['id']),
    'hoa_don' => array_map('invoice_public', q_all('SELECT * FROM hoa_don WHERE khach_id = ? ORDER BY id DESC LIMIT 12', [$k['id']])),
    'ngan_hang' => ['stk' => NGAN_HANG_STK, 'ten' => NGAN_HANG_TEN],
]);
