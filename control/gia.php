<?php
// Bảng giá: sửa giá tháng, bật / tắt bán từng mức. Giá mới áp dụng cho hóa đơn lập sau đó.
require __DIR__ . '/lib/boot.php';
require_operator();
if (is_post()) {
    $n = 0; $bad = false;
    foreach (is_array($_POST['gia'] ?? null) ? $_POST['gia'] : [] as $id => $g) {
        if (!is_string($g) || !preg_match('/^\d{1,9}$/', $g)) { $bad = true; continue; }
        $n += q('UPDATE muc_gia SET gia_thang = ?, dang_ban = ? WHERE id = ?', [(int)$g, empty($_POST['ban'][$id]) ? 0 : 1, (int)$id])->rowCount();
    }
    if ($n) audit('Sửa bảng giá', null, "$n mức");
    flash($bad ? 'err' : 'ok', $bad ? 'Giá phải là số nguyên không âm; các dòng sai không được lưu.' : "Đã lưu bảng giá ($n mức thay đổi).");
    redirect('gia.php');
}
ct_header('Bảng giá', 'gia.php');
echo page_head('Bảng giá') . '<p class="alert info">Giá nạp sẵn là giá mẫu. Hãy đối chiếu chi phí Azure trước khi bán.</p><form method="post">' . csrf_field();
foreach (MUC_TEN as $l => $t) echo panel($t, table(['Tên', 'Cấu hình', 'Mã Azure', 'Giá tháng (đ)', 'Đang bán'], array_map(fn($m) => [e($m['ten']), e(spec_text($m)), '<code>' . e($l === 'luu_tru' ? '—' : $m['ma']) . '</code>',
    '<input type="number" min="0" step="1000" name="gia[' . $m['id'] . ']" value="' . $m['gia_thang'] . '" aria-label="Giá ' . e($m['ten']) . '" style="width:140px">', '<input type="checkbox" name="ban[' . $m['id'] . ']" value="1" style="width:auto" aria-label="Bán ' . e($m['ten']) . '"' . ($m['dang_ban'] ? ' checked' : '') . '>'], prices($l))));
echo '<button class="btn" type="submit">Lưu bảng giá</button></form>';
ct_footer();
