<?php
// Hóa đơn. Nâng cấp chỉ được đưa vào hàng đợi khi hóa đơn chuyển sang "đã trả".

function invoice_get(int $id): ?array
{
    $h = q_one('SELECT * FROM hoa_don WHERE id = ?', [$id]);
    if ($h) foreach (['id', 'khach_id', 'so_tien'] as $c) $h[$c] = (int)$h[$c];
    return $h;
}

/** Chạy $fn trong giao dịch. */
function ctx(callable $fn): mixed
{
    db()->beginTransaction();
    try { $r = $fn(); db()->commit(); return $r; } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

function invoice_insert(array $d): array
{
    q('INSERT INTO hoa_don (khach_id, loai, muc_loai, muc_ma, mo_ta, so_tien, ky_tu, ky_den) VALUES (?,?,?,?,?,?,?,?)',
        [$d['khach_id'], $d['loai'], $d['muc_loai'] ?? null, $d['muc_ma'] ?? null, $d['mo_ta'], $d['so_tien'], $d['ky_tu'] ?? null, $d['ky_den'] ?? null]);
    $id = (int)db()->lastInsertId();
    q('UPDATE hoa_don SET so = ? WHERE id = ?', [sprintf('SK%06d', $id), $id]);
    return invoice_get($id);
}

/** Báo giá nâng cấp: [tiền trả ngay, mức mới]. Ném DomainException khi không nâng được. */
function upgrade_quote(array $k, string $loai, string $ma): array
{
    if (!isset(MUC_COT[$loai])) throw new DomainException('Loại tài nguyên không hợp lệ.');
    $p = prices($loai); $cur = $p[$k[MUC_COT[$loai]]] ?? null; $new = $p[$ma] ?? null;
    if (!$new || !$new['dang_ban']) throw new DomainException('Mức này không có trong bảng giá.');
    if (!$cur || $new['thu_tu'] <= $cur['thu_tu'] || $new['gia_thang'] < $cur['gia_thang']) throw new DomainException('Chỉ nâng được lên mức cao hơn mức đang dùng.');
    $days = max(1, (int)round((strtotime($k['ky_den']) - strtotime('today')) / 86400));
    return [max(1000, prorate($cur['gia_thang'], $new['gia_thang'], $days)), $new];
}

/** Lập hóa đơn nâng cấp cho khách. */
function invoice_upgrade(int $khachId, string $loai, string $ma): array
{
    return ctx(function () use ($khachId, $loai, $ma) {
        // Khóa dòng khách để hai yêu cầu cùng lúc không tạo hai hóa đơn
        $k = q_one('SELECT * FROM khach WHERE id = ? FOR UPDATE', [$khachId]);
        if (!$k || $k['trang_thai'] !== 'hoat_dong') throw new DomainException('Dịch vụ chưa hoạt động nên chưa nâng cấp được.');
        if ($k['ngung_luc']) throw new DomainException('Dịch vụ đã ngừng thuê.');
        if ($k['ky_den'] < date('Y-m-d')) throw new DomainException('Dịch vụ đã quá hạn. Vui lòng thanh toán hóa đơn tháng trước khi nâng cấp.');
        [$tien, $new] = upgrade_quote($k, $loai, $ma);
        // Còn hóa đơn chờ trả, hoặc đã trả nhưng chưa nâng xong
        if (upgrade_pending($khachId, $loai)) throw new DomainException(MUC_TEN[$loai] . ' đang có một yêu cầu nâng cấp đang chờ xử lý.');
        if (downgrade_pending($khachId)) throw new DomainException('Đang hạ cấp tài nguyên. Vui lòng chờ xong rồi đặt nâng cấp.');
        return invoice_insert(['khach_id' => $khachId, 'loai' => 'nang_cap', 'muc_loai' => $loai, 'muc_ma' => $ma, 'so_tien' => $tien,
            'mo_ta' => 'Nâng cấp ' . mb_strtolower(MUC_TEN[$loai]) . ' lên ' . spec_text($new) . ' đến hết kỳ ' . date('d/m/Y', strtotime($k['ky_den']))]);
    });
}

/**
 * Xác nhận đã nhận tiền. Lần đầu trả true; hóa đơn đã trả / đã hủy trả false và không làm gì.
 * Ném DomainException khi phải xử lý việc khác trước.
 */
function invoice_paid(int $id, int $adminId): bool
{
    return ctx(function () use ($id, $adminId) {
        $h = q_one('SELECT * FROM hoa_don WHERE id = ? FOR UPDATE', [$id]);
        if (!$h || $h['trang_thai'] !== 'cho_tt') return false;
        $k = q_one('SELECT * FROM khach WHERE id = ? FOR UPDATE', [$h['khach_id']]);
        if ($h['loai'] === 'nang_cap' && $k['trang_thai'] !== 'hoat_dong') throw new DomainException('Khách không ở trạng thái hoạt động. Mở lại khách rồi hãy xác nhận hóa đơn nâng cấp.');
        // Gia hạn khi nâng cấp còn dang dở sẽ cho dùng mức mới cả kỳ sau với giá cũ
        if ($h['loai'] === 'hang_thang' && ($cho = q_val("SELECT h.so FROM hoa_don h LEFT JOIN tac_vu t ON t.hoa_don_id = h.id WHERE h.khach_id = ? AND h.loai = 'nang_cap'
                AND (h.trang_thai = 'cho_tt' OR (h.trang_thai = 'da_tt' AND t.trang_thai <> 'xong')) LIMIT 1", [$k['id']]))) {
            throw new DomainException("Hóa đơn nâng cấp $cho chưa xong. Hãy xác nhận hoặc hủy, chờ nâng cấp xong rồi gia hạn: tiền tháng có thể thay đổi.");
        }
        if ($h['loai'] === 'hang_thang' && downgrade_pending((int)$k['id'])) throw new DomainException('Khách đang được hạ cấp. Chờ xong rồi gia hạn: tiền tháng sẽ thay đổi.');
        q("UPDATE hoa_don SET trang_thai = 'da_tt', tra_luc = NOW(), xac_nhan_boi = ? WHERE id = ?", [$adminId, $id]);
        if ($h['loai'] === 'nang_cap') job_push((int)$h['khach_id'], 'nang_cap', ['loai' => $h['muc_loai'], 'ma' => $h['muc_ma']], $id);
        else {
            q('UPDATE khach SET ky_tu = ?, ky_den = ? WHERE id = ?', [$h['ky_tu'], $h['ky_den'], $h['khach_id']]);
            // Đang bị khóa vì quá hạn thì mở lại
            if ($k['ly_do_khoa'] === 'qua_han') {
                q('UPDATE khach SET ly_do_khoa = NULL, mo_lai_luc = NOW() WHERE id = ?', [$k['id']]);
                job_push((int)$k['id'], 'mo_lai');
            }
        }
        audit('Xác nhận đã nhận tiền', $h['so'], money((int)$h['so_tien']), $adminId);
        return true;
    });
}

/** Hủy hóa đơn nâng cấp chưa trả. */
function invoice_cancel(int $id, ?int $adminId): bool
{
    $n = q("UPDATE hoa_don SET trang_thai = 'da_huy' WHERE id = ? AND trang_thai = 'cho_tt' AND loai = 'nang_cap'", [$id])->rowCount();
    if ($n) audit('Hủy hóa đơn', invoice_get($id)['so'], null, $adminId);
    return $n > 0;
}

/** Lập hóa đơn tháng cho khách sắp hết kỳ (còn từ 7 ngày trở xuống). Trả về số hóa đơn vừa lập. */
function invoice_monthly(): int
{
    $n = 0;
    foreach (q_all("SELECT k.* FROM khach k WHERE k.trang_thai = 'hoat_dong' AND k.ngung_luc IS NULL AND k.ky_den <= CURDATE() + INTERVAL 7 DAY
                    AND NOT EXISTS (SELECT 1 FROM hoa_don h WHERE h.khach_id = k.id AND h.loai = 'hang_thang' AND h.ky_tu = k.ky_den)") as $k) {
        $den = date('Y-m-d', strtotime($k['ky_den'] . ' +' . KY_NGAY . ' days'));
        invoice_insert(['khach_id' => $k['id'], 'loai' => 'hang_thang', 'so_tien' => tenant_price($k), 'ky_tu' => $k['ky_den'], 'ky_den' => $den,
            'mo_ta' => 'Thuê dịch vụ từ ' . date('d/m/Y', strtotime($k['ky_den'])) . ' đến ' . date('d/m/Y', strtotime($den))]);
        $n++;
    }
    return $n;
}
