<?php
// Trang giới thiệu công khai: các gói dịch vụ và đăng ký cho trung tâm mới. Không cần đăng nhập.
require __DIR__ . '/lib/boot.php';
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$goi = packages(); $error = null; $old = [];
$chon = get_str('goi'); $kv = get_str('khu_vuc');
$tc = []; foreach (MUC_COT as $loai => $_) $tc[$loai] = get_str($loai) ?: GOI['co_ban'][$loai];

if (is_post()) {
    csrf_check();
    foreach (['ten', 'dien_thoai', 'email', 'khu_vuc', 'goi', 'vm', 'db', 'luu_tru'] as $c) $old[$c] = post_str($c, 200);
    $chon = $old['goi'];
    if ($chon === 'tuy_chinh') foreach (MUC_COT as $loai => $_) $tc[$loai] = $old[$loai];
    try {
        // Ô bẫy "website" bị ẩn: người thật để trống, máy gửi rác thường điền
        if (post_str('website') === '') registration_create($old, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        redirect('gioithieu.php?xong=1');
    } catch (DomainException $e) { $error = $e->getMessage(); }
}
$kv = in_array($old['khu_vuc'] ?? $kv, regions(), true) ? ($old['khu_vuc'] ?? $kv) : regions()[0];
$rieng = custom_package($tc);
$dk = $chon === 'tuy_chinh' ? $rieng : ($goi[$chon] ?? null); // cấu hình đang đăng ký
$qs = 'goi=' . $chon . ($chon === 'tuy_chinh' ? '&' . http_build_query($tc) : '');
?>
<!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Các gói dịch vụ – <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>"></head>
<body><main class="gt">
<header class="gt-dau">
  <h1><?= e(APP_NAME) ?></h1><p class="note"><em><?= e(APP_SLOGAN) ?></em></p>
  <p>Phần mềm quản lý học sinh, lớp học và giáo viên cho trung tâm ngoại ngữ. Mỗi trung tâm có máy chủ, database và địa chỉ web riêng.</p>
  <p class="note"><a href="#goi">Xem các gói</a> · <a href="<?= e(url('login.php')) ?>">Đăng nhập quản trị dịch vụ</a></p>
</header>
<?php if (get_str('xong') === '1'): ?><div class="alert ok" role="status">Đã nhận đăng ký. Nhà cung cấp sẽ liên hệ với bạn để xác nhận và bàn giao tài khoản.</div><?php endif; ?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>

<div class="gt-vai">
  <div class="panel"><h3>Quản trị trung tâm</h3><p>Mở lớp, xếp lớp, quản lý khóa học và tài khoản, xuất Excel.</p></div>
  <div class="panel"><h3>Giáo viên</h3><p>Xem lịch dạy, điểm danh, giao bài giảng, nhập điểm.</p></div>
  <div class="panel"><h3>Học sinh</h3><p>Xem lịch học, tải bài giảng, nộp bài tập, xem kết quả.</p></div>
</div>

<h2 id="goi">Chọn gói dịch vụ</h2>
<div class="gt-goi">
<?php foreach ($goi as $ma => $g): $vm = $g['muc']['vm']; $db = $g['muc']['db']; ?>
  <form class="gt-the<?= $ma === $chon ? ' chon' : '' ?>" method="get" action="<?= e(url('gioithieu.php')) ?>#dang-ky">
    <input type="hidden" name="goi" value="<?= e($ma) ?>">
    <div class="gt-ten"><b><?= e($g['ten']) ?></b><span><?= e($g['mo_ta']) ?></span></div>
    <p class="gt-gia"><b><?= e(number_format($g['gia_thang'], 0, ',', '.')) ?></b><span>VNĐ / 1 tháng</span></p>
    <ul>
      <li>Khu vực:
        <?php foreach (regions() as $r): ?><label><input type="radio" name="khu_vuc" value="<?= e($r) ?>"<?= $r === $kv ? ' checked' : '' ?>> <?= e(region_text($r)) ?></label><?php endforeach; ?></li>
      <li>CPU máy chủ: <b><?= e($vm['vcpu']) ?> vCPU</b></li>
      <li>RAM máy chủ: <b><?= e((float)$vm['ram_gb']) ?> GB</b></li>
      <li>Database: <b><?= e(spec_text($db)) ?></b></li>
      <li>Dung lượng database: <b><?= e(spec_text($g['muc']['luu_tru'])) ?></b></li>
      <li>Kết nối: <b>HTTPS</b></li>
      <li>Sao lưu database: <b>tự động</b></li>
    </ul>
    <button class="btn" type="submit">Đăng ký</button>
  </form>
<?php endforeach; ?>
</div>

<h2 id="tuy-chinh">Tùy chỉnh cấu hình</h2>
<form class="gt-the gt-rieng<?= $chon === 'tuy_chinh' ? ' chon' : '' ?>" method="get" action="<?= e(url('gioithieu.php')) ?>#dang-ky">
  <input type="hidden" name="goi" value="tuy_chinh">
  <ul>
  <?php foreach (MUC_TEN as $loai => $ten): $ban = array_filter(prices($loai), fn($m) => $m['dang_ban']); ?>
    <li><?= e($ten) ?>:
      <?php foreach ($ban as $ma => $m): ?><label><input type="radio" name="<?= e($loai) ?>" value="<?= e($ma) ?>" data-gia="<?= $m['gia_thang'] ?>" required<?= $ma === $tc[$loai] ? ' checked' : '' ?>> <?= e(spec_text($m)) ?></label><?php endforeach; ?></li>
  <?php endforeach; ?>
    <li>Khu vực:
      <?php foreach (regions() as $r): ?><label><input type="radio" name="khu_vuc" value="<?= e($r) ?>"<?= $r === $kv ? ' checked' : '' ?>> <?= e(region_text($r)) ?></label><?php endforeach; ?></li>
  </ul>
  <p class="gt-gia"><b data-tong><?= $rieng ? e(number_format($rieng['gia_thang'], 0, ',', '.')) : '—' ?></b><span>VNĐ / 1 tháng</span></p>
  <button class="btn" type="submit">Đăng ký</button>
</form>

<?php if ($dk): ?>
<h2 id="dang-ky">Đăng ký <?= $chon === 'tuy_chinh' ? 'cấu hình tùy chỉnh' : 'gói ' . e($dk['ten']) ?></h2>
<?php if ($chon === 'tuy_chinh'): ?><p style="text-align:center"><?= e(implode(' · ', ['Máy chủ ' . spec_text($dk['muc']['vm']), 'database ' . spec_text($dk['muc']['db']), spec_text($dk['muc']['luu_tru'])])) ?> · <b><?= e(money($dk['gia_thang'])) ?>/tháng</b></p><?php endif; ?>
<form method="post" class="form" action="<?= e(url('gioithieu.php?' . $qs)) ?>#dang-ky"><?= csrf_field() ?><input type="hidden" name="goi" value="<?= e($chon) ?>">
  <?php if ($chon === 'tuy_chinh') foreach ($tc as $loai => $ma): ?><input type="hidden" name="<?= e($loai) ?>" value="<?= e($ma) ?>"><?php endforeach; ?>
  <?= input_field('ten', 'Tên trung tâm', $old['ten'] ?? '', ['required' => true, 'attrs' => ' maxlength="100"']) ?>
  <?= input_field('dien_thoai', 'Số điện thoại', $old['dien_thoai'] ?? '', ['type' => 'tel', 'required' => true, 'attrs' => ' maxlength="18"']) ?>
  <?= input_field('email', 'Email', $old['email'] ?? '', ['type' => 'email']) ?>
  <div><input type="hidden" name="khu_vuc" value="<?= e($kv) ?>">Khu vực máy chủ: <b><?= e(region_text($kv)) ?></b></div>
  <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
  <div class="full"><button class="btn" type="submit">Gửi đăng ký</button></div>
</form>
<?php endif; ?>
</main><script src="<?= e(asset('assets/js/app.js')) ?>" defer></script></body></html>
