<?php
// Hạ cấp máy web và database. Người vận hành hoặc chính khách đặt được; không lập hóa đơn, không hoàn tiền kỳ đang dùng.
// Dung lượng database không hạ được: Azure chỉ cho tăng.
const HA_CAP_LOAI = ['vm', 'db'];

/** Các mức thấp hơn mức khách đang dùng, cao xuống thấp. */
function downgrade_options(array $k, string $loai): array
{
    $p = prices($loai); $cur = $p[$k[MUC_COT[$loai]]] ?? null;
    return $cur ? array_reverse(array_filter($p, fn($m) => $m['dang_ban'] && $m['thu_tu'] < $cur['thu_tu'] && $m['gia_thang'] <= $cur['gia_thang'])) : [];
}

/** Hóa đơn nâng cấp chưa xong (chờ trả, hoặc đã trả mà máy chưa đổi) của một loại tài nguyên, null nếu không có. */
function upgrade_pending(int $khachId, string $loai): ?string
{
    return q_val("SELECT h.so FROM hoa_don h LEFT JOIN tac_vu t ON t.hoa_don_id = h.id WHERE h.khach_id = ? AND h.loai = 'nang_cap' AND h.muc_loai = ?
                  AND (h.trang_thai = 'cho_tt' OR (h.trang_thai = 'da_tt' AND t.trang_thai <> 'xong')) LIMIT 1", [$khachId, $loai]) ?: null;
}

/** Đang có tác vụ hạ cấp chưa xong. */
function downgrade_pending(int $khachId): bool
{
    return (bool)q_val("SELECT 1 FROM tac_vu WHERE khach_id = ? AND loai = 'ha_cap' AND trang_thai IN ('cho','dang_chay') LIMIT 1", [$khachId]);
}

/** Cảnh báo khi RAM đang dùng chiếm quá 80% RAM của mức mới; chuỗi rỗng khi ổn. */
function downgrade_warning(array $cur, array $new, ?float $ram): string
{
    if ($ram === null) return 'Chưa có số liệu RAM để kiểm tra.';
    $dung = $ram * (float)$cur['ram_gb'] / 100;
    $so = fn($x) => rtrim(rtrim(number_format((float)$x, 1, ',', ''), '0'), ',');
    return $dung > 0.8 * (float)$new['ram_gb'] ? "RAM đang dùng khoảng {$so($dung)} GB, mức mới chỉ có {$so($new['ram_gb'])} GB: có thể chạy chậm hoặc dừng." : '';
}

/** Đưa việc hạ cấp vào hàng đợi, trả về mã tác vụ. Ném DomainException khi không hạ được. */
function downgrade_request(int $khachId, string $loai, string $ma, Cloud $c): int
{
    if ($loai === 'luu_tru') throw new DomainException('Dung lượng database chỉ tăng được, không giảm được.');
    if (!in_array($loai, HA_CAP_LOAI, true)) throw new DomainException('Loại tài nguyên không hợp lệ.');
    $check = function (?array $k) use ($khachId, $loai, $ma) {
        if (!$k || $k['trang_thai'] !== 'hoat_dong') throw new DomainException('Chỉ hạ cấp được khi khách đang hoạt động.');
        if ($k['ngung_luc']) throw new DomainException('Dịch vụ đã ngừng thuê.');
        if (!isset(downgrade_options($k, $loai)[$ma])) throw new DomainException('Chỉ hạ được xuống mức thấp hơn mức đang dùng.');
        if ($so = upgrade_pending($khachId, $loai)) throw new DomainException("Hóa đơn nâng cấp $so chưa xong. Hãy hủy hoặc hoàn tất trước khi hạ cấp.");
        if (q_val("SELECT 1 FROM tac_vu WHERE khach_id = ? AND trang_thai IN ('cho','dang_chay') LIMIT 1", [$khachId])) throw new DomainException('Khách đang có tác vụ chưa xong. Hãy chờ xong rồi hạ cấp.');
    };
    // Hỏi Azure trước, ngoài giao dịch, để không giữ khóa trong lúc chờ mạng
    $check($k = tenant_get($khachId));
    if ($why = $c->capacity($k, $loai, $ma)) throw new DomainException($why);
    return ctx(function () use ($khachId, $loai, $ma, $check) {
        $check(q_one('SELECT * FROM khach WHERE id = ? FOR UPDATE', [$khachId]));
        return job_push($khachId, 'ha_cap', ['loai' => $loai, 'ma' => $ma]);
    });
}

/** RAM đang dùng không vừa RAM của mức mới: khách không được tự hạ, phải nhờ người vận hành. */
function downgrade_too_small(array $cur, array $new, ?float $ram): bool
{
    return $ram !== null && $ram * (float)$cur['ram_gb'] / 100 >= (float)$new['ram_gb'];
}

/** Khách tự hạ cấp: thêm điều kiện còn hạn và RAM đang dùng phải vừa mức mới. */
function downgrade_by_tenant(array $k, string $loai, string $ma, Cloud $c): int
{
    if ($k['ky_den'] < date('Y-m-d')) throw new DomainException('Dịch vụ đã quá hạn. Vui lòng thanh toán hóa đơn tháng trước khi hạ cấp.');
    if (in_array($loai, HA_CAP_LOAI, true) && ($m = downgrade_options($k, $loai)[$ma] ?? null) && downgrade_too_small(prices($loai)[$k[MUC_COT[$loai]]], $m, tenant_usage($k)[$loai . '_ram']))
        throw new DomainException('RAM đang dùng nhiều hơn RAM của mức này nên không tự hạ được. Vui lòng liên hệ nhà cung cấp.');
    return downgrade_request((int)$k['id'], $loai, $ma, $c);
}

/** Lần hạ cấp gần nhất để báo cho khách: đang chờ/đang chạy, hoặc vừa lỗi trong 24 giờ. Không kèm lỗi chi tiết của Azure. */
function downgrade_status(int $khachId): ?array
{
    $j = q_one("SELECT du_lieu, trang_thai, xong_luc >= NOW() - INTERVAL 1 DAY moi FROM tac_vu WHERE khach_id = ? AND loai = 'ha_cap' ORDER BY id DESC LIMIT 1", [$khachId]);
    if (!$j || $j['trang_thai'] === 'xong' || ($j['trang_thai'] === 'loi' && !$j['moi'])) return null;
    $d = json_decode($j['du_lieu'], true); $m = prices($d['loai'])[$d['ma']] ?? null;
    return ['trang_thai' => $j['trang_thai'], 'mo_ta' => MUC_TEN[$d['loai']] . ' → ' . ($m ? spec_text($m) : $d['ma'])];
}
