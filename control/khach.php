<?php
// Khách hàng: tạo mới, xem chi tiết, hạ cấp, tạm khóa, mở lại, ngừng thuê (xóa hẳn sau XOA_SAU_NGAY ngày).
require __DIR__ . '/lib/boot.php';
$me = require_operator();
$slip = null; $old = [];
$dk = get_int('dk') ? registration_get(get_int('dk')) : null;   // tạo khách từ một đăng ký
if ($dk && $dk['trang_thai'] !== 'moi') $dk = null;

/** Sinh bí mật cho khách mới; mật khẩu quản trị gốc chỉ trả về để hiện một lần. */
function new_secrets(string $token): array
{
    $pw = temp_password();
    return [['token' => $token, 'db_admin_pass' => 'Aa1' . bin2hex(random_bytes(18)), 'db_app_pass' => 'Aa1' . bin2hex(random_bytes(18)), 'admin_hash' => password_hash($pw, PASSWORD_DEFAULT)], $pw];
}

if (is_post()) {
    $act = post_str('action'); $id = post_int('id'); $k = $id ? tenant_get($id) : null;
    if ($act === 'tao') {
        foreach (['vm', 'db', 'luu_tru'] as $c) $old[$c] = post_str($c, 40);
        foreach (['ma', 'ten', 'email', 'khu_vuc', 'goi'] as $c) $old[$c] = post_str($c, 120);
        // Mã khách do hệ thống sinh: giá trị gửi lên sai dạng KH + 6 số bị bỏ qua và sinh mã mới
        if (!preg_match('/^kh\d{6}$/i', $old['ma'])) $old['ma'] = '';
        set_time_limit(120);
        $r = guarded(fn() => tenant_create($old));
        if ($r) {
            [$s, $pw] = new_secrets($r[1]);
            audit('Tạo khách', $r[0]['ma'], $r[0]['khu_vuc']);
            tenant_provision(cloud(), $r[0], $s);
            if ($dk) registration_done((int)$dk['id']);
            $slip = [tenant_get($r[0]['id']), $pw]; $old = []; $dk = null;
        }
    } elseif ($act === 'tao_lai' && $k && $k['trang_thai'] === 'loi') {
        $t = bin2hex(random_bytes(32));
        q("UPDATE khach SET token_bam = ?, trang_thai = 'dang_tao' WHERE id = ?", [hash('sha256', $t), $k['id']]);
        [$s, $pw] = new_secrets($t);
        audit('Tạo lại khách', $k['ma']);
        tenant_provision(cloud(), $k, $s);
        $slip = [tenant_get($k['id']), $pw];
    } else {
        if ($act === 'chay_lai') flash(job_retry((int)post_int('tac_vu')) ? 'ok' : 'err', 'Đã xử lý yêu cầu chạy lại tác vụ.');
        if ($k && $act === 'ha_cap') {
            $loai = post_str('loai', 10); $muc = post_str('ma', 40);
            try {
                if (guarded(fn() => downgrade_request($k['id'], $loai, $muc, cloud()))) { audit(CT_LABEL['tv_loai']['ha_cap'], $k['ma'], MUC_TEN[$loai] . ' → ' . $muc); flash('ok', "Đã đưa vào hàng đợi: Hạ cấp tài nguyên {$k['ma']}."); }
            } catch (RuntimeException $e) { flash('err', 'Chưa hỏi được Azure, chưa thay đổi gì: ' . $e->getMessage()); }
        }
        if ($k && $act === 'tam_khoa' && $k['trang_thai'] === 'hoat_dong') {
            if (q_val("SELECT 1 FROM tac_vu WHERE khach_id = ? AND loai = ? AND trang_thai IN ('cho','dang_chay')", [$id, $act])) flash('err', 'Yêu cầu này đang được xử lý.');
            else { job_push($id, $act); audit(CT_LABEL['tv_loai'][$act], $k['ma']); flash('ok', 'Đã đưa vào hàng đợi: ' . CT_LABEL['tv_loai'][$act] . " {$k['ma']}."); }
        }
        $lam = ['mo_lai' => ['reopen_tenant', 'Mở lại', 'Đã đưa vào hàng đợi: Mở lại'], 'ngung' => ['cancel_rent', 'Ngừng thuê', 'Đã ghi nhận ngừng thuê'], 'khoi_phuc' => ['restore_rent', 'Khôi phục thuê', 'Đã khôi phục']][$act] ?? null;
        if ($k && $lam && guarded(function () use ($lam, $id) { $lam[0]($id); return true; })) { audit($lam[1], $k['ma']); flash('ok', "{$lam[2]} {$k['ma']}."); }
        redirect('khach.php' . ($k ? '?ma=' . $k['ma'] : (get_str('ma') ? '?ma=' . rawurlencode(get_str('ma')) : '')));
    }
}

$view = !$slip && get_str('ma') !== '' ? q_one('SELECT * FROM khach WHERE ma = ?', [get_str('ma')]) : null;
ct_header($view['ten'] ?? 'Khách hàng', 'khach.php');
if ($dk && !$old) $old = ['ten' => $dk['ten'], 'email' => $dk['email'], 'khu_vuc' => $dk['khu_vuc'], 'goi' => $dk['goi'], 'vm' => $dk['vm_ma'], 'db' => $dk['db_ma'], 'luu_tru' => $dk['luu_tru_ma']];

if ($slip) {
    [$k, $pw] = $slip;
    echo page_head('Khách ' . $k['ten']);
    if ($k['trang_thai'] === 'loi') echo '<div class="alert err" role="alert">Chưa tạo được máy: ' . e(q_val("SELECT loi FROM tac_vu WHERE khach_id = ? ORDER BY id DESC LIMIT 1", [$k['id']])) . '</div><p><a class="btn" href="' . e(url('khach.php?ma=' . $k['ma'])) . '">Xem khách</a></p>';
    else echo panel('Thông tin bàn giao – chỉ hiện một lần', '<dl class="info"><dt>Địa chỉ</dt><dd>' . e($k['url']) . '</dd><dt>Tên đăng nhập</dt><dd class="once">admin</dd><dt>Mật khẩu tạm</dt><dd class="once" id="mk-tam">' . e($pw)
        . '</dd></dl><p class="note">Ghi lại ngay: tải lại trang sẽ không xem lại được. Khách phải đổi mật khẩu ở lần đăng nhập đầu tiên. Máy và database cần vài phút tới khoảng 20 phút để sẵn sàng.</p><p><a class="btn" href="' . e(url('khach.php?ma=' . $k['ma'])) . '">Theo dõi tiến độ</a></p>');
} elseif ($view) {
    $k = $view; $p = fn($l) => prices($l)[$k[MUC_COT[$l]]] ?? null;
    echo page_head($k['ten']);
    $xoa_luc = $k['ngung_luc'] ? date('d/m/Y', strtotime($k['ngung_luc'] . ' +' . XOA_SAU_NGAY . ' days')) : null;
    if ($k['trang_thai'] === 'da_xoa') { $btn = ''; echo '<div class="alert err" role="status">Đã ngừng thuê. Máy và database đã xóa; chỉ còn hồ sơ và hóa đơn.</div>'; }
    elseif ($xoa_luc) { $btn = action_button('khoi_phuc', ['id' => $k['id']], 'Khôi phục', 'btn sm'); echo '<div class="alert err" role="alert">Khách đã ngừng thuê ngày ' . e(fmt_date($k['ngung_luc'])) . '. Máy và database sẽ bị xóa hẳn sau ngày ' . e($xoa_luc) . '.</div>'; }
    else {
        $btn = $k['trang_thai'] === 'hoat_dong' ? action_button('tam_khoa', ['id' => $k['id']], 'Tạm khóa', 'btn sm ghost', "Tạm khóa {$k['ma']}? Máy web và database sẽ tắt, người dùng của khách không vào được.")
            : ($k['trang_thai'] === 'tam_khoa' ? action_button('mo_lai', ['id' => $k['id']], 'Mở lại', 'btn sm') : ($k['trang_thai'] === 'loi' ? action_button('tao_lai', ['id' => $k['id']], 'Tạo lại', 'btn sm') : ''));
        if ($k['trang_thai'] !== 'dang_tao') $btn .= ' ' . action_button('ngung', ['id' => $k['id']], 'Ngừng thuê', 'btn sm ghost', "Ngừng thuê {$k['ma']}? Máy tắt ngay, hóa đơn chờ bị hủy. Sau " . XOA_SAU_NGAY . ' ngày máy và database bị xóa hẳn, không lấy lại được.');
        if ($k['ly_do_khoa'] === 'qua_han') echo '<div class="alert err" role="alert">Đang tạm khóa do quá hạn thanh toán từ ' . e(fmt_date($k['ky_den'])) . '. Xác nhận hóa đơn tháng thì tự mở lại.</div>';
    }
    echo '<div class="cols">' . panel('Thông tin', '<dl class="info"><dt>Mã</dt><dd>' . e(ma_hien($k['ma'])) . '</dd><dt>Trạng thái</dt><dd>' . ct_tag('khach', $k['trang_thai']) . '</dd><dt>Địa chỉ</dt><dd><a href="' . e($k['url']) . '" target="_blank" rel="noopener">' . e($k['url'])
        . '</a></dd><dt>Khu vực</dt><dd>' . e($k['khu_vuc']) . '</dd><dt>Phiên bản</dt><dd>' . e($k['phien_ban'] ?? '—') . '</dd><dt>Kỳ hiện tại</dt><dd>' . e(fmt_date($k['ky_tu']) . ' – ' . fmt_date($k['ky_den'])) . '</dd><dt>Tín hiệu cuối</dt><dd>' . e(fmt_date($k['nhip_cuoi'], 'H:i d/m/Y')) . '</dd></dl>', $btn)
        . panel('Mức sử dụng', usage_panel(tenant_usage($k))) . '</div>';
    echo panel('Gói đang dùng: ' . package_name($k) . ' · ' . money(tenant_price($k)) . '/tháng', table(['Tài nguyên', 'Mức', 'Giá tháng'], array_map(fn($l) => [e(MUC_TEN[$l]), e(($m = $p($l)) ? spec_text($m) : '—'), e(money($m['gia_thang'] ?? 0))], array_keys(MUC_COT))));
    if ($k['trang_thai'] === 'hoat_dong' && !$k['ngung_luc']) {
        $u = tenant_usage($k); $rows = [];
        foreach (HA_CAP_LOAI as $l) foreach (downgrade_options($k, $l) as $m) {
            $w = downgrade_warning($p($l), $m, $u[$l . '_ram']);
            $rows[] = [e(MUC_TEN[$l]), e($m['ten']) . '<br><small class="note">' . e(spec_text($m)) . '</small>', e(money($m['gia_thang'])), '<span class="note">' . e($w) . '</span>',
                action_button('ha_cap', ['id' => $k['id'], 'loai' => $l, 'ma' => $m['ma']], 'Hạ cấp', 'btn sm ghost', 'Hạ ' . mb_strtolower(MUC_TEN[$l]) . " của {$k['ma']} xuống " . spec_text($m) . '? ' . ($w ? "$w " : '') . 'Website sẽ gián đoạn trong lúc đổi. Không hoàn tiền kỳ đang dùng.')];
        }
        echo panel('Hạ cấp', table(['Tài nguyên', 'Mức mới', 'Giá tháng', 'Lưu ý', ''], $rows, 'Máy web và database đang ở mức thấp nhất.')
            . '<p class="note">Giá mới áp dụng từ kỳ sau, không hoàn tiền kỳ đang dùng. Dữ liệu giữ nguyên. Dung lượng database không giảm được.</p>');
    }
    echo panel('Hóa đơn', table(['Số', 'Nội dung', 'Số tiền', 'Trạng thái'], array_map(fn($h) => ['<a href="' . e(url('hoadon.php?id=' . $h['id'])) . '">' . e($h['so']) . '</a>', e($h['mo_ta']), e(money((int)$h['so_tien'])), ct_tag('hd', $h['trang_thai'])],
        q_all('SELECT * FROM hoa_don WHERE khach_id = ? ORDER BY id DESC LIMIT 20', [$k['id']])), 'Chưa có hóa đơn.'));
    // Hiện 20 tác vụ mới nhất, mỗi lần bấm xem thêm 20 tác vụ cũ hơn. Lấy dư một dòng để biết còn nữa không
    $so = max(20, min(1000, (int)get_str('tv')));
    $tv = q_all('SELECT t.*, k.ma FROM tac_vu t JOIN khach k ON k.id = t.khach_id WHERE t.khach_id = ? ORDER BY t.id DESC LIMIT ' . ($so + 1), [$k['id']]);
    $trang = fn(int $n) => e(url('khach.php?ma=' . $k['ma'] . ($n > 20 ? '&tv=' . $n : '') . '#tac-vu'));
    $them = (count($tv) > $so ? '<a class="btn sm ghost" href="' . $trang($so + 20) . '">Xem tác vụ cũ hơn</a> ' : '')
        . ($so > 20 ? '<a class="btn sm ghost" href="' . $trang(20) . '">Thu gọn</a>' : '');
    echo '<div id="tac-vu">' . panel('Tác vụ', jobs_table(array_slice($tv, 0, $so)) . ($them ? '<p>' . $them . '</p>' : '')) . '</div>';
} else {
    if (get_str('ma') !== '') echo '<div class="alert err">Không tìm thấy khách.</div>';
    echo page_head('Khách hàng');
    $opt = array_map(fn($g) => $g['ten'] . ' · ' . spec_text($g['muc']['vm']) . ' · database ' . spec_text($g['muc']['db']) . ', ' . spec_text($g['muc']['luu_tru']) . ' · ' . money($g['gia_thang']) . '/tháng', packages());
    $ma = preg_match('/^kh\d{6}$/i', $old['ma'] ?? '') && !q_val('SELECT 1 FROM khach WHERE ma = ?', [strtolower($old['ma'])]) ? strtolower($old['ma']) : tenant_new_code();
    $an = '';
    if (($old['goi'] ?? '') === 'tuy_chinh' && ($r = custom_package($old))) {
        $opt['tuy_chinh'] = 'Tùy chỉnh · ' . spec_text($r['muc']['vm']) . ' · database ' . spec_text($r['muc']['db']) . ', ' . spec_text($r['muc']['luu_tru']) . ' · ' . money($r['gia_thang']) . '/tháng';
        foreach (MUC_COT as $loai => $_) $an .= '<input type="hidden" name="' . $loai . '" value="' . e($old[$loai]) . '">';
    }
    echo panel($dk ? 'Tạo khách từ đăng ký của ' . $dk['ten'] : 'Tạo khách mới', '<form method="post" class="form" style="border:0;padding:0;margin:0" onsubmit="this.querySelector(\'button\').disabled=true">' . csrf_field() . '<input type="hidden" name="action" value="tao">' . $an
        . input_field('ma', 'Mã khách', ma_hien($ma), ['required' => true, 'hint' => 'Tạo ngẫu nhiên, nằm trong địa chỉ web, không đổi được', 'attrs' => ' readonly'])
        . input_field('ten', 'Tên trung tâm', $old['ten'] ?? '', ['required' => true, 'attrs' => ' maxlength="100"'])
        . input_field('email', 'Email liên hệ', $old['email'] ?? '', ['type' => 'email'])
        . select_field('khu_vuc', 'Khu vực Azure', array_combine(regions(), regions()), $old['khu_vuc'] ?? '')
        . select_field('goi', 'Cấu hình máy chủ', $opt, ($old['goi'] ?? '') ?: 'co_ban', ['full' => true])
        . '<div class="full"><button class="btn" type="submit">Tạo khách</button> <span class="note">' . (CLOUD === 'azure' ? 'Azure bắt đầu tính tiền máy và database ngay khi tạo.' : 'Chạy thử: tạo database thật trên máy này.') . '</span></div></form>');
    echo panel('Danh sách', table(['Mã', 'Tên', 'Trạng thái', 'Khu vực', 'Giá tháng', 'Hết kỳ'], array_map(fn($k) => ['<a href="' . e(url('khach.php?ma=' . $k['ma'])) . '">' . e(ma_hien($k['ma'])) . '</a>', e($k['ten']), ct_tag('khach', $k['trang_thai']), e($k['khu_vuc']), e(money(tenant_price($k))), e(fmt_date($k['ky_den']))],
        q_all('SELECT * FROM khach ORDER BY ma')), 'Chưa có khách.'));
}
ct_footer();
