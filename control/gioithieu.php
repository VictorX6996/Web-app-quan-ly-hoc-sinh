<?php
// Trang giới thiệu công khai: các gói dịch vụ và đăng ký cho trung tâm mới. Không cần đăng nhập.
require __DIR__ . '/lib/boot.php';
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$goi = packages(); $error = null; $old = [];
$chon = get_str('goi'); $kv = get_str('khu_vuc');

if (is_post()) {
    csrf_check();
    foreach (['ten', 'dien_thoai', 'email', 'khu_vuc', 'goi'] as $c) $old[$c] = post_str($c, 200);
    $chon = $old['goi'];
    try {
        // Ô bẫy "website" bị ẩn: người thật để trống, máy gửi rác thường điền
        if (post_str('website') === '') registration_create($old, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        redirect('gioithieu.php?xong=1');
    } catch (DomainException $e) { $error = $e->getMessage(); }
}
$kv = in_array($old['khu_vuc'] ?? $kv, regions(), true) ? ($old['khu_vuc'] ?? $kv) : regions()[0];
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

<?php if (isset($goi[$chon])): ?>
<h2 id="dang-ky">Đăng ký gói <?= e($goi[$chon]['ten']) ?></h2>
<form method="post" class="form" action="<?= e(url('gioithieu.php?goi=' . $chon)) ?>#dang-ky"><?= csrf_field() ?><input type="hidden" name="goi" value="<?= e($chon) ?>">
  <?= input_field('ten', 'Tên trung tâm', $old['ten'] ?? '', ['required' => true, 'attrs' => ' maxlength="100"']) ?>
  <?= input_field('dien_thoai', 'Số điện thoại', $old['dien_thoai'] ?? '', ['type' => 'tel', 'required' => true, 'attrs' => ' maxlength="18"']) ?>
  <?= input_field('email', 'Email', $old['email'] ?? '', ['type' => 'email']) ?>
  <div><input type="hidden" name="khu_vuc" value="<?= e($kv) ?>">Khu vực máy chủ: <b><?= e(region_text($kv)) ?></b><br><span class="note">Muốn đổi thì chọn lại ở gói phía trên rồi bấm Đăng ký.</span></div>
  <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
  <div class="full"><button class="btn" type="submit">Gửi đăng ký</button> <span class="note">Chưa phải trả tiền. Thông tin chỉ dùng để liên hệ về dịch vụ.</span></div>
</form>
<?php endif; ?>
</main></body></html>
