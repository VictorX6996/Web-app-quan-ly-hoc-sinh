<?php
// Nạp ở đầu mọi trang của web quản trị.
declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
foreach (['db', 'helpers', 'form', 'layout', 'mucdung', 'taikhoan'] as $f) require_once APP_ROOT . "/includes/$f.php";
foreach (['cloud', 'gia', 'khach', 'dangky', 'hoadon', 'hacap', 'thue', 'tacvu', 'phathanh', 'vietqr', 'qr', 'giaodien'] as $f) require_once __DIR__ . "/$f.php";

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if (!is_dir(DATA_DIR . '/sessions')) @mkdir(DATA_DIR . '/sessions', 0700, true);
session_save_path(DATA_DIR . '/sessions');
ini_set('session.gc_maxlifetime', (string)(SESSION_IDLE_MIN * 60 + 600));
ini_set('session.gc_probability', '1');
session_name('SONGKAQT');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

/** Người vận hành đang đăng nhập, hoặc null. */
function operator(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    if (empty($_SESSION['qt']) || time() - ($_SESSION['luc'] ?? 0) > SESSION_IDLE_MIN * 60) { unset($_SESSION['qt']); return $u = null; }
    $u = q_one('SELECT id, ten_dang_nhap, mat_khau FROM quan_tri WHERE id = ?', [$_SESSION['qt']]);
    // Đổi mật khẩu thì các phiên cũ hết hiệu lực
    if (!$u || !hash_equals($_SESSION['dau'] ?? '', hash('sha256', $u['mat_khau']))) { unset($_SESSION['qt']); return $u = null; }
    $_SESSION['luc'] = time();
    return $u;
}

/** Bắt buộc đăng nhập; kiểm tra CSRF cho mọi POST. */
function require_operator(): array
{
    $u = operator() ?? redirect('login.php');
    if (is_post()) csrf_check();
    return $u;
}

/** Chạy thao tác nghiệp vụ, đổi DomainException thành thông báo. */
function guarded(callable $fn): mixed
{
    try { return $fn(); } catch (DomainException $e) { flash('err', $e->getMessage()); return null; }
}
