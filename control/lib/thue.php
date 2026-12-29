<?php
// Quá hạn thanh toán và ngừng thuê.
// Quá hạn: sau AN_HAN_NGAY ngày thì tự tạm khóa (dữ liệu còn nguyên), trả tiền thì tự mở lại.
// Ngừng thuê: tắt máy ngay, sau XOA_SAU_NGAY ngày xóa hẳn máy và database. Chỉ khách được bấm Ngừng thuê mới bị xóa.
const AN_HAN_NGAY = 7;
const XOA_SAU_NGAY = 30;

/** Đang có tác vụ chưa xong. */
function tenant_busy(int $id): bool
{
    return (bool)q_val("SELECT 1 FROM tac_vu WHERE khach_id = ? AND trang_thai IN ('cho','dang_chay') LIMIT 1", [$id]);
}

/** Người vận hành mở lại khách đang tạm khóa; khách quá hạn được thêm AN_HAN_NGAY ngày. */
function reopen_tenant(int $id): void
{
    $k = tenant_get($id);
    if ($k['ngung_luc']) throw new DomainException('Khách đã ngừng thuê. Hãy bấm Khôi phục.');
    if ($k['trang_thai'] !== 'tam_khoa') throw new DomainException('Khách không ở trạng thái tạm khóa.');
    if (tenant_busy($id)) throw new DomainException('Khách đang có tác vụ chưa xong.');
    q('UPDATE khach SET ly_do_khoa = NULL, mo_lai_luc = NOW() WHERE id = ?', [$id]);
    job_push($id, 'mo_lai');
}

/** Khách không thuê nữa. */
function cancel_rent(int $id): void
{
    ctx(function () use ($id) {
        $k = q_one('SELECT * FROM khach WHERE id = ? FOR UPDATE', [$id]);
        if (!$k || $k['ngung_luc'] || !in_array($k['trang_thai'], ['hoat_dong', 'tam_khoa', 'loi'], true)) throw new DomainException('Khách này không ngừng thuê được.');
        if (tenant_busy($id)) throw new DomainException('Khách đang có tác vụ chưa xong. Hãy chờ xong rồi thử lại.');
        q('UPDATE khach SET ngung_luc = NOW(), ly_do_khoa = NULL WHERE id = ?', [$id]);
        q("UPDATE hoa_don SET trang_thai = 'da_huy' WHERE khach_id = ? AND trang_thai = 'cho_tt'", [$id]);
        if ($k['trang_thai'] === 'hoat_dong') job_push($id, 'tam_khoa');
    });
}

/** Thuê lại khi dữ liệu chưa bị xóa. */
function restore_rent(int $id): void
{
    ctx(function () use ($id) {
        $k = q_one('SELECT * FROM khach WHERE id = ? FOR UPDATE', [$id]);
        if (!$k || $k['trang_thai'] === 'da_xoa') throw new DomainException('Máy và database đã xóa, không khôi phục được.');
        if (!$k['ngung_luc']) throw new DomainException('Khách này không ở trạng thái ngừng thuê.');
        // Đã bắt đầu xóa (kể cả xóa lỗi giữa chừng) thì tài nguyên không còn đủ
        if (tenant_busy($id) || q_val("SELECT 1 FROM tac_vu WHERE khach_id = ? AND loai = 'xoa' LIMIT 1", [$id])) throw new DomainException('Khách đang có tác vụ chưa xong hoặc đã bắt đầu xóa.');
        q('UPDATE khach SET ngung_luc = NULL, mo_lai_luc = NOW() WHERE id = ?', [$id]);
        // Hóa đơn của kỳ kế tiếp đã hủy lúc ngừng thuê: đưa lại, vì mỗi kỳ chỉ có một hóa đơn tháng
        q("UPDATE hoa_don SET trang_thai = 'cho_tt' WHERE khach_id = ? AND loai = 'hang_thang' AND trang_thai = 'da_huy' AND ky_tu = ?", [$id, $k['ky_den']]);
        if ($k['trang_thai'] === 'tam_khoa') job_push($id, 'mo_lai');
    });
}

/** Worker gọi định kỳ: tạm khóa khách quá hạn, xóa khách đã ngừng thuê đủ lâu. */
function rent_sweep(): void
{
    // Tác vụ cùng loại gần nhất bị lỗi thì chờ người vận hành bấm Chạy lại, không tự đẩy thêm
    $push = function (int $id, string $loai): bool {
        $last = q_one('SELECT loai, trang_thai FROM tac_vu WHERE khach_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        if (tenant_busy($id) || ($last && $last['loai'] === $loai && $last['trang_thai'] === 'loi')) return false;
        job_push($id, $loai);
        return true;
    };
    foreach (q_all("SELECT id, ma FROM khach WHERE trang_thai = 'hoat_dong' AND ngung_luc IS NULL AND ky_den < CURDATE() - INTERVAL " . AN_HAN_NGAY . " DAY
                    AND (mo_lai_luc IS NULL OR mo_lai_luc < NOW() - INTERVAL " . AN_HAN_NGAY . " DAY)") as $k) {
        if (!$push((int)$k['id'], 'tam_khoa')) continue;
        q("UPDATE khach SET ly_do_khoa = 'qua_han' WHERE id = ?", [$k['id']]);
        audit('Tự tạm khóa do quá hạn', $k['ma']);
    }
    foreach (q_all("SELECT id, ma FROM khach WHERE trang_thai IN ('tam_khoa','loi') AND ngung_luc < NOW() - INTERVAL " . XOA_SAU_NGAY . " DAY") as $k) {
        if ($push((int)$k['id'], 'xoa')) audit('Xóa máy và database', $k['ma'], 'đã ngừng thuê quá ' . XOA_SAU_NGAY . ' ngày');
    }
}
