<?php
// POST {loai, ma}: lập hóa đơn nâng cấp.  POST {huy: "SK000001"}: hủy hóa đơn nâng cấp chưa trả của chính mình.
require __DIR__ . '/_api.php';
[$k, $d] = api_begin('POST');
try {
    if (is_string($d['huy'] ?? null)) {
        $id = q_val('SELECT id FROM hoa_don WHERE so = ? AND khach_id = ?', [$d['huy'], $k['id']]);
        if (!$id || !invoice_cancel((int)$id, null)) throw new DomainException('Không hủy được hóa đơn này.');
        api_out(200, ['ok' => true]);
    }
    $loai = is_string($d['loai'] ?? null) ? $d['loai'] : ''; $ma = is_string($d['ma'] ?? null) ? $d['ma'] : '';
    upgrade_quote($k, $loai, $ma);
    // Hỏi Azure trước khi thu tiền: khu vực hết hạn mức thì không lập hóa đơn
    if ($why = cloud()->capacity($k, $loai, $ma)) throw new DomainException($why);
    $h = invoice_upgrade($k['id'], $loai, $ma);
    audit('Khách đặt nâng cấp', $h['so'], $k['ma'] . ': ' . $h['mo_ta']);
    api_out(200, ['hoa_don' => invoice_public($h)]);
} catch (DomainException $e) {
    api_out(422, ['loi' => $e->getMessage()]);
}
