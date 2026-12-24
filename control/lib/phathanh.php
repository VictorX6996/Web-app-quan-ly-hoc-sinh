<?php
// Phát hành phiên bản: cập nhật lần lượt từng khách; một khách lỗi thì dừng, khách sau giữ bản cũ.

/** Bắt đầu đợt phát hành. Gọi lại cùng mã phiên bản (vd chạy lại CI) thì tiếp tục đợt đó. */
function rollout_start(string $v): int
{
    if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z.\-]{0,39}$/', $v)) throw new DomainException('Mã phiên bản không hợp lệ.');
    $r = q_one('SELECT * FROM phien_ban WHERE ma = ?', [$v]);
    if (q_val("SELECT 1 FROM phien_ban WHERE trang_thai = 'dang_phat_hanh' AND ma <> ?", [$v])) {
        // Bản mới hơn thay bản đang phát hành dở: khách chưa cập nhật sẽ lên thẳng bản mới
        q("UPDATE phien_ban SET trang_thai = 'xong', ghi_chu = ?, xong_luc = NOW() WHERE trang_thai = 'dang_phat_hanh' AND ma <> ?", ["Được thay bằng $v", $v]);
        q("DELETE FROM tac_vu WHERE loai = 'cap_nhat' AND trang_thai = 'cho'");
    }
    if ($r) { q("UPDATE phien_ban SET trang_thai = 'dang_phat_hanh', ghi_chu = NULL, xong_luc = NULL, tao_luc = NOW() WHERE id = ?", [$r['id']]); return (int)$r['id']; }
    q('INSERT INTO phien_ban (ma) VALUES (?)', [$v]);
    return (int)db()->lastInsertId();
}

/** Một bước của đợt phát hành đang chạy (worker gọi mỗi vòng). */
function rollout_step(): void
{
    $r = q_one("SELECT * FROM phien_ban WHERE trang_thai = 'dang_phat_hanh' ORDER BY id DESC LIMIT 1");
    if (!$r) return;
    $end = fn(string $tt, ?string $note) => q('UPDATE phien_ban SET trang_thai = ?, ghi_chu = ?, xong_luc = NOW() WHERE id = ?', [$tt, $note, $r['id']]);
    $last = q_one("SELECT t.trang_thai, t.loi, k.ma FROM tac_vu t JOIN khach k ON k.id = t.khach_id WHERE t.loai = 'cap_nhat' AND t.tao_luc >= ? ORDER BY t.id DESC LIMIT 1", [$r['tao_luc']]);
    if ($last && in_array($last['trang_thai'], ['cho', 'dang_chay'], true)) return;
    if ($last && $last['trang_thai'] === 'loi') { $end('loi', mb_substr("Dừng ở khách {$last['ma']}: {$last['loi']}", 0, 255)); return; }
    $next = q_one("SELECT id FROM khach WHERE trang_thai = 'hoat_dong' AND (phien_ban IS NULL OR phien_ban <> ?) ORDER BY id LIMIT 1", [$r['ma']]);
    if ($next) job_push((int)$next['id'], 'cap_nhat', ['phien_ban' => $r['ma']]);
    else $end('xong', null);
}

/** Phiên bản đã phát hành trọn vẹn gần nhất; khách mới được cài bản này. */
function release_current(): ?string
{
    return q_val("SELECT ma FROM phien_ban WHERE trang_thai <> 'loi' ORDER BY id DESC LIMIT 1");
}
