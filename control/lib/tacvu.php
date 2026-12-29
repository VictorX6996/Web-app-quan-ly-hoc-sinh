<?php
// Hàng đợi tác vụ hạ tầng. Mỗi khách chạy một tác vụ một lúc; khách khác nhau chạy độc lập.
const JOB_MAX_TRY = 8;
const JOB_TIMEOUT_MIN = 60;

function job_push(int $khachId, string $loai, array $duLieu = [], ?int $hoaDonId = null): int
{
    q('INSERT INTO tac_vu (khach_id, loai, du_lieu, hoa_don_id) VALUES (?,?,?,?)', [$khachId, $loai, json_encode($duLieu), $hoaDonId]);
    return (int)db()->lastInsertId();
}

/** Chạy lại tác vụ lỗi (trừ tạo khách: cần mật khẩu mới, xem tenant_provision; trừ hạ cấp: đặt lại để được kiểm tra lại từ đầu). */
function job_retry(int $id): bool
{
    return q("UPDATE tac_vu SET trang_thai = 'cho', lan_thu = 0, thu_lai_luc = NULL, loi = NULL, thao_tac = NULL WHERE id = ? AND trang_thai = 'loi' AND loai NOT IN ('tao','ha_cap')", [$id])->rowCount() > 0;
}

/** Tạo máy cho khách: gọi ngay vì mật khẩu chỉ có trong yêu cầu này, không được lưu vào hàng đợi. */
function tenant_provision(Cloud $c, array $k, array $secrets): int
{
    // Ghi ngay là đang chạy: worker không được nhặt tác vụ này trong lúc trang web còn đang gọi Azure
    q("INSERT INTO tac_vu (khach_id, loai, du_lieu, trang_thai, thao_tac, bat_dau) VALUES (?, 'tao', '[]', 'dang_chay', 'dang_tao', NOW())", [$k['id']]);
    $id = (int)db()->lastInsertId();
    q('UPDATE khach SET url = ? WHERE id = ?', [$c->url($k), $k['id']]);
    try {
        $op = $c->create($k, $secrets);
        q('UPDATE tac_vu SET thao_tac = ?, bat_dau = NOW() WHERE id = ?', [$op, $id]);
        if ($op === null) job_done(q_one('SELECT * FROM tac_vu WHERE id = ?', [$id]));
    } catch (Throwable $e) {
        job_fail(q_one('SELECT * FROM tac_vu WHERE id = ?', [$id]), $e->getMessage());
    }
    return $id;
}

/** Gọi thao tác hạ tầng tương ứng với tác vụ. */
function job_start(Cloud $c, array $j): ?string
{
    $k = tenant_get((int)$j['khach_id']); $d = json_decode($j['du_lieu'], true);
    return match ($j['loai']) {
        'nang_cap', 'ha_cap' => match ($d['loai']) {
            'vm'      => $c->resizeVm($k, $d['ma']),
            'db'      => $c->resizeDb($k, $d['ma']),
            'luu_tru' => $c->growStorage($k, (int)(prices('luu_tru')[$d['ma']]['gb'] ?? throw new RuntimeException('Mức dung lượng không còn trong bảng giá.'))),
        },
        'tam_khoa' => $c->suspend($k),
        'mo_lai'   => $c->resume($k),
        'xoa'      => $c->destroy($k),
        'cap_nhat' => $c->deploy($k, $d['phien_ban']),
        default    => throw new RuntimeException('Tác vụ không hỗ trợ.'),
    };
}

/** Hạ tầng báo xong: ghi kết quả vào hồ sơ khách. */
function job_done(array $j): void
{
    ctx(function () use ($j) {
        $kid = (int)$j['khach_id']; $d = json_decode($j['du_lieu'], true);
        if (in_array($j['loai'], ['nang_cap', 'ha_cap'], true)) {
            q('UPDATE khach SET ' . MUC_COT[$d['loai']] . ' = ? WHERE id = ?', [$d['ma'], $kid]);
            // Hóa đơn tháng sau đã lập theo giá cũ thì tính lại
            q("UPDATE hoa_don SET so_tien = ? WHERE khach_id = ? AND loai = 'hang_thang' AND trang_thai = 'cho_tt' AND ky_tu >= (SELECT ky_den FROM khach WHERE id = ?)", [tenant_price(tenant_get($kid)), $kid, $kid]);
        }
        if ($j['loai'] === 'tam_khoa') q("UPDATE khach SET trang_thai = 'tam_khoa' WHERE id = ?", [$kid]);
        if ($j['loai'] === 'mo_lai') q("UPDATE khach SET trang_thai = 'hoat_dong' WHERE id = ?", [$kid]);
        // Giữ hồ sơ và hóa đơn; đổi bản băm token để token cũ hết hiệu lực
        if ($j['loai'] === 'xoa') q("UPDATE khach SET trang_thai = 'da_xoa', token_bam = ? WHERE id = ?", [bin2hex(random_bytes(32)), $kid]);
        // Khách bị tạm khóa trong lúc phát hành bản mới thì mở lại xong sẽ cập nhật
        if ($j['loai'] === 'mo_lai' && ($v = release_current()) && $v !== tenant_get($kid)['phien_ban']) job_push($kid, 'cap_nhat', ['phien_ban' => $v]);
        if ($j['loai'] === 'cap_nhat') q('UPDATE khach SET phien_ban = ? WHERE id = ?', [$d['phien_ban'], $kid]);
        q("UPDATE tac_vu SET trang_thai = 'xong', xong_luc = NOW(), loi = NULL WHERE id = ?", [$j['id']]);
    });
}

function job_fail(array $j, string $msg): void
{
    q("UPDATE tac_vu SET trang_thai = 'loi', xong_luc = NOW(), loi = ? WHERE id = ?", [mb_substr($msg, 0, 2000), $j['id']]);
    if ($j['loai'] === 'tao') q("UPDATE khach SET trang_thai = 'loi' WHERE id = ? AND trang_thai = 'dang_tao'", [$j['khach_id']]);
}

/** Lỗi tạm thời: trả về hàng đợi, lần sau cách xa hơn; quá số lần thì báo hỏng. */
function job_later(array $j, string $msg): void
{
    $n = (int)$j['lan_thu'] + 1;
    if ($n >= JOB_MAX_TRY) { job_fail($j, $msg); return; }
    q("UPDATE tac_vu SET trang_thai = 'cho', thao_tac = NULL, lan_thu = ?, loi = ?, thu_lai_luc = NOW() + INTERVAL ? SECOND WHERE id = ?", [$n, mb_substr($msg, 0, 2000), min(900, 30 * 2 ** ($n - 1)), $j['id']]);
}

/** Một vòng: hỏi tiến độ tác vụ đang chạy, rồi bắt đầu tác vụ mới cho khách đang rảnh. Chỉ gọi từ worker (một tiến trình). */
function jobs_tick(Cloud $c): void
{
    foreach (q_all("SELECT *, bat_dau < NOW() - INTERVAL " . JOB_TIMEOUT_MIN . " MINUTE qua_gio, bat_dau < NOW() - INTERVAL 5 MINUTE qua_5p FROM tac_vu WHERE trang_thai = 'dang_chay' ORDER BY id") as $j) {
        try {
            if ($j['thao_tac'] === 'dang_tao') { if ($j['qua_5p']) job_fail($j, 'Trang web bị ngắt khi đang tạo máy. Bấm Tạo lại.'); }
            elseif ($j['thao_tac'] === 'dang_goi') job_fail($j, 'Tiến trình bị ngắt khi đang gọi Azure. Kiểm tra trạng thái rồi chạy lại.');
            elseif ($j['thao_tac'] === null || $c->poll($j['thao_tac'])) job_done($j);
            elseif ($j['qua_gio']) job_fail($j, 'Quá ' . JOB_TIMEOUT_MIN . ' phút mà Azure chưa xong. Kiểm tra trên Azure Portal rồi chạy lại.');
        } catch (CloudRetry) {
            // Chỉ là không hỏi được tiến độ: thao tác vẫn đang chạy, vòng sau hỏi lại
            if ($j['qua_gio']) job_fail($j, 'Không hỏi được tiến độ từ Azure.');
        } catch (Throwable $e) {
            job_fail($j, $e->getMessage());
        }
    }
    foreach (q_all("SELECT t.* FROM tac_vu t WHERE t.trang_thai = 'cho' AND (t.thu_lai_luc IS NULL OR t.thu_lai_luc <= NOW())
                    AND t.id = (SELECT MIN(x.id) FROM tac_vu x WHERE x.khach_id = t.khach_id AND x.trang_thai IN ('cho','dang_chay')) ORDER BY t.id") as $j) {
        // Ghi "đang chạy" trước khi gọi: tiến trình chết giữa chừng thì không gọi lặp
        q("UPDATE tac_vu SET trang_thai = 'dang_chay', bat_dau = NOW(), thao_tac = 'dang_goi' WHERE id = ?", [$j['id']]);
        try {
            $op = job_start($c, $j);
            q('UPDATE tac_vu SET thao_tac = ? WHERE id = ?', [$op, $j['id']]);
            if ($op === null) job_done($j);
        } catch (CloudRetry $e) {
            job_later($j, $e->getMessage());
        } catch (Throwable $e) {
            job_fail($j, $e->getMessage());
        }
    }
}
