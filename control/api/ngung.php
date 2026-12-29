<?php
// POST {xac_nhan: true}: khách tự ngừng thuê dịch vụ của chính mình. Sau XOA_SAU_NGAY ngày dữ liệu bị xóa hẳn.
require __DIR__ . '/_api.php';
[$k, $d] = api_begin('POST');
if (($d['xac_nhan'] ?? null) !== true) api_out(422, ['loi' => 'Chưa xác nhận ngừng thuê.']);
try {
    cancel_rent((int)$k['id']);
    audit('Khách tự ngừng thuê', $k['ma']);
    api_out(200, ['ok' => true]);
} catch (DomainException $e) {
    api_out(422, ['loi' => $e->getMessage()]);
}
