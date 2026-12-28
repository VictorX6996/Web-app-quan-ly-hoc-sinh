<?php
// POST {loai, ma}: khách tự hạ cấp máy web hoặc database của chính mình.
require __DIR__ . '/_api.php';
[$k, $d] = api_begin('POST');
try {
    $loai = is_string($d['loai'] ?? null) ? $d['loai'] : ''; $ma = is_string($d['ma'] ?? null) ? $d['ma'] : '';
    downgrade_by_tenant($k, $loai, $ma, cloud());
    audit('Khách đặt hạ cấp', $k['ma'], MUC_TEN[$loai] . ' → ' . $ma);
    api_out(200, ['mo_ta' => MUC_TEN[$loai] . ' → ' . spec_text(prices($loai)[$ma])]);
} catch (DomainException $e) {
    api_out(422, ['loi' => $e->getMessage()]);
}
