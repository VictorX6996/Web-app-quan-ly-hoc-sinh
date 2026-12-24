<?php
// Nhật ký hệ thống: chỉ xem và lọc. Ứng dụng chỉ ghi thêm, không có chức năng sửa hay xóa nhật ký.
require dirname(__DIR__) . '/includes/bootstrap.php';
// Chỉ quản trị viên được vào
$u = require_role('admin');

// Bộ lọc: từ ngày, đến ngày, tài khoản, hành động, từ khóa
$from = get_str('tu', 10);
$to = get_str('den', 10);
$acc = get_str('tk', 50);
$act = get_str('hd', 80);
$kw = get_str('q', 100);

// Ghép điều kiện lọc
$where = ['1=1']; $params = [];
if (valid_date($from)) { $where[] = 'n.thoi_gian >= ?'; $params[] = "$from 00:00:00"; }
if (valid_date($to))   { $where[] = 'n.thoi_gian <= ?'; $params[] = "$to 23:59:59"; }
if ($acc !== '')       { $where[] = 'n.ten_dang_nhap = ?'; $params[] = $acc; }
if ($act !== '')       { $where[] = 'n.hanh_dong = ?'; $params[] = $act; }
if ($kw !== '')        { $where[] = '(n.doi_tuong LIKE ? OR n.chi_tiet LIKE ?)'; array_push($params, like($kw), like($kw)); }
$w = implode(' AND ', $where);

// Đếm tổng, phân trang, lấy các dòng mới nhất trước
$total = (int)q_val("SELECT COUNT(*) FROM nhat_ky n WHERE $w", $params);
[$off, $pager] = paginate($total, 'p');
$rows = q_all("SELECT n.* FROM nhat_ky n WHERE $w ORDER BY n.id DESC LIMIT " . PER_PAGE . " OFFSET $off", $params);

// Danh sách tài khoản và hành động để chọn trong ô lọc
$accounts = array_column(q_all('SELECT DISTINCT ten_dang_nhap FROM nhat_ky WHERE ten_dang_nhap IS NOT NULL ORDER BY ten_dang_nhap'), 'ten_dang_nhap');
$actions = array_column(q_all('SELECT DISTINCT hanh_dong FROM nhat_ky ORDER BY hanh_dong'), 'hanh_dong');

// In các lựa chọn cho ô lọc, đánh dấu lựa chọn hiện tại
$opt = function (array $list, string $cur, string $all): string {
    $h = '<option value="">' . e($all) . '</option>';
    foreach ($list as $v) $h .= '<option value="' . e($v) . '"' . ($v === $cur ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h;
};
// Các hành động cần chú ý (tô đỏ)
$warn = ['Đăng nhập thất bại', 'Tạm khóa đăng nhập', 'Đăng nhập bị chặn', 'Truy cập trái quyền', 'Phục hồi dữ liệu'];

// Hiển thị form lọc và bảng nhật ký
render_header('Nhật ký hệ thống', 'admin/nhatky.php');
echo page_head('Nhật ký hệ thống');
echo panel('Bộ lọc & kết quả',
    '<form class="tools" method="get">'
    . '<input type="date" name="tu" value="' . e($from) . '" aria-label="Từ ngày">'
    . '<input type="date" name="den" value="' . e($to) . '" aria-label="Đến ngày">'
    . '<select name="tk" aria-label="Tài khoản">' . $opt($accounts, $acc, 'Mọi tài khoản') . '</select>'
    . '<select name="hd" aria-label="Hành động">' . $opt($actions, $act, 'Mọi hành động') . '</select>'
    . '<input type="search" name="q" value="' . e($kw) . '" placeholder="Đối tượng, chi tiết..." aria-label="Từ khóa">'
    . '<button class="btn" type="submit">Lọc</button>'
    . ($from || $to || $acc || $act || $kw ? '<a class="btn ghost" href="?">Bỏ lọc</a>' : '') . '</form>'
    . '<p class="note">' . $total . ' dòng</p>'
    . table(['Thời gian', 'Tài khoản', 'Hành động', 'Đối tượng', 'Chi tiết', 'IP'], array_map(fn($r) => [
        e(fmt_date($r['thoi_gian'], 'd/m/Y H:i:s')), e($r['ten_dang_nhap'] ?? '—'),
        in_array($r['hanh_dong'], $warn, true) ? tag($r['hanh_dong'], 'r') : e($r['hanh_dong']),
        e($r['doi_tuong'] ?? ''), '<span style="white-space:normal">' . e($r['chi_tiet'] ?? '') . '</span>', e($r['ip'] ?? ''),
    ], $rows), 'Không có dòng nhật ký phù hợp.') . $pager);
render_footer();
