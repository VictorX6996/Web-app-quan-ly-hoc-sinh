<?php
// Khung giao diện web quản trị và các mảnh dùng lại.
const CT_MENU = ['index.php' => 'Tổng quan', 'khach.php' => 'Khách hàng', 'dangky.php' => 'Đăng ký mới', 'hoadon.php' => 'Hóa đơn', 'gia.php' => 'Bảng giá', 'phienban.php' => 'Phiên bản'];
const CT_LABEL = [
    'khach'  => ['dang_tao' => ['Đang tạo', 'y'], 'hoat_dong' => ['Hoạt động', 'g'], 'tam_khoa' => ['Tạm khóa', 'r'], 'loi' => ['Tạo lỗi', 'r'], 'da_xoa' => ['Đã xóa', '']],
    'hd'     => ['cho_tt' => ['Chờ thanh toán', 'y'], 'da_tt' => ['Đã thanh toán', 'g'], 'da_huy' => ['Đã hủy', '']],
    'tv'     => ['cho' => ['Đang chờ', 'y'], 'dang_chay' => ['Đang chạy', 'y'], 'xong' => ['Xong', 'g'], 'loi' => ['Lỗi', 'r']],
    'tv_loai' => ['tao' => 'Tạo máy và database', 'nang_cap' => 'Nâng cấp tài nguyên', 'ha_cap' => 'Hạ cấp tài nguyên', 'tam_khoa' => 'Tạm khóa', 'mo_lai' => 'Mở lại', 'cap_nhat' => 'Cập nhật phiên bản', 'xoa' => 'Xóa máy và database'],
    'pb'     => ['dang_phat_hanh' => ['Đang phát hành', 'y'], 'xong' => ['Xong', 'g'], 'loi' => ['Dừng do lỗi', 'r']],
];

function ct_tag(string $g, ?string $v): string
{
    $x = CT_LABEL[$g][$v ?? ''] ?? null;
    return is_array($x) ? tag($x[0], $x[1]) : e($x ?? $v);
}

function ct_header(string $title, string $active): void
{
    $u = operator(); ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> – <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
<div class="app">
  <aside class="side">
    <a class="brand" href="<?= e(url('index.php')) ?>"><i></i><?= e(APP_NAME) ?><small><?= e(APP_SLOGAN) ?></small></a>
    <nav aria-label="Chức năng">
    <?php foreach (CT_MENU as $f => $t): ?>
      <a href="<?= e(url($f)) ?>" class="<?= $f === $active ? 'on' : '' ?>"<?= $f === $active ? ' aria-current="page"' : '' ?>><?= e($t) ?></a>
    <?php endforeach; ?>
    </nav>
  </aside>
  <div class="main">
    <div class="bar"><?= CLOUD === 'local' ? tag('Chạy thử trên máy: CPU, RAM chỉ mô phỏng', 'y') : '' ?><span class="sp"></span><span><?= e($u['ten_dang_nhap'] ?? '') ?></span>
      <form method="post" action="<?= e(url('logout.php')) ?>" style="margin:0"><?= csrf_field() ?><button class="btn sm ghost" type="submit">Đăng xuất</button></form></div>
    <main class="content">
      <?= flash_html() ?>
<?php }

function ct_footer(): void
{
    echo '</main></div></div></body></html>';
}

/** Mã QR + hướng dẫn chuyển khoản; chưa cấu hình tài khoản thì nói rõ. */
function pay_box(array $h): string
{
    try {
        $svg = qr_svg(vietqr_payload(NGAN_HANG_BIN, NGAN_HANG_STK, (int)$h['so_tien'], $h['so']));
    } catch (DomainException) {
        return '<p class="alert err">Chưa cấu hình tài khoản nhận tiền (NGAN_HANG_BIN, NGAN_HANG_STK, NGAN_HANG_TEN trong tệp cấu hình của web quản trị).</p>';
    }
    return '<div class="qr">' . $svg . '<dl class="info"><dt>Số tài khoản</dt><dd>' . e(NGAN_HANG_STK) . '</dd><dt>Chủ tài khoản</dt><dd>' . e(NGAN_HANG_TEN)
        . '</dd><dt>Số tiền</dt><dd>' . e(money((int)$h['so_tien'])) . '</dd><dt>Nội dung</dt><dd>' . e($h['so']) . '</dd></dl></div>';
}

/** Bảng tác vụ, có nút chạy lại cho tác vụ lỗi. */
function jobs_table(array $rows): string
{
    return table(['Lúc', 'Khách', 'Việc', 'Trạng thái', 'Ghi chú', ''], array_map(function ($j) {
        $d = json_decode($j['du_lieu'], true) ?: [];
        $x = $d['phien_ban'] ?? (isset($d['loai']) ? MUC_TEN[$d['loai']] . ' → ' . $d['ma'] : '');
        return [e(date('H:i d/m', strtotime($j['tao_luc']))), '<a href="' . e(url('khach.php?ma=' . $j['ma'])) . '">' . e(ma_hien($j['ma'])) . '</a>',
            e(CT_LABEL['tv_loai'][$j['loai']]) . ($x ? '<br><small class="note">' . e($x) . '</small>' : ''), ct_tag('tv', $j['trang_thai']),
            '<span class="note">' . e(mb_substr((string)$j['loi'], 0, 300)) . '</span>',
            $j['trang_thai'] === 'loi' && !in_array($j['loai'], ['tao', 'cap_nhat', 'ha_cap'], true) ? action_button('chay_lai', ['tac_vu' => $j['id']], 'Chạy lại') : ''];
    }, $rows), 'Chưa có tác vụ.');
}
