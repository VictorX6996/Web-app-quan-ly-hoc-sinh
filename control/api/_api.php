<?php
// Khung API cho máy khách: JSON, xác thực bằng token riêng của từng khách. Khách luôn được xác định từ token, không từ dữ liệu gửi lên.
declare(strict_types=1);
require dirname(__DIR__) . '/config.php';
ini_set('display_errors', '0');
require APP_ROOT . '/includes/db.php';
foreach (['cloud', 'gia', 'khach', 'hoadon', 'hacap', 'thue', 'tacvu', 'phathanh', 'vietqr', 'qr'] as $f) require_once dirname(__DIR__) . "/lib/$f.php";

function api_out(int $code, array $d): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Kiểm tra phương thức + token; trả về [khách, dữ liệu gửi lên]. */
function api_begin(string $method): array
{
    // Apache + mod_php không đưa Authorization vào $_SERVER, phải lấy từ tiêu đề gốc
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) $auth = array_change_key_case(getallheaders())['authorization'] ?? '';
    $k = preg_match('/^Bearer (\S+)$/', $auth, $m) ? tenant_by_token($m[1]) : null;
    if (!$k) api_out(401, ['loi' => 'Không xác thực được.']);
    if ($_SERVER['REQUEST_METHOD'] !== $method) api_out(405, ['loi' => 'Sai phương thức.']);
    $d = $method === 'POST' ? json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true) : [];
    return [$k, is_array($d) ? $d : []];
}
set_exception_handler(function (Throwable $e) { error_log((string)$e); api_out(500, ['loi' => 'Hệ thống đang bận, vui lòng thử lại.']); });

/** Hóa đơn gửi cho khách; hóa đơn chờ trả kèm mã QR. */
function invoice_public(array $h): array
{
    $r = ['so' => $h['so'], 'loai' => $h['loai'], 'mo_ta' => $h['mo_ta'], 'so_tien' => (int)$h['so_tien'], 'trang_thai' => $h['trang_thai'], 'tao_luc' => $h['tao_luc'],
        'tien_trinh' => q_val('SELECT trang_thai FROM tac_vu WHERE hoa_don_id = ?', [$h['id']]), 'qr' => null];
    if ($h['trang_thai'] === 'cho_tt') try { $r['qr'] = qr_svg(vietqr_payload(NGAN_HANG_BIN, NGAN_HANG_STK, $r['so_tien'], $h['so'])); } catch (DomainException) {}
    return $r;
}
