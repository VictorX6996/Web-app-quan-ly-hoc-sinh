<?php
// Chế độ bảo trì: có tệp DATA_DIR/bao_tri thì mọi trang trả 503 (deploy/capnhat.sh bật khi cập nhật, tắt khi xong).

/** Đang bảo trì thì in trang thông báo rồi dừng. */
function maintenance_guard(): void
{
    if (PHP_SAPI === 'cli' || !is_file(DATA_DIR . '/bao_tri')) return;
    http_response_code(503);
    header('Retry-After: 120');
    header('Cache-Control: no-store');
    $ten = htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8');
    exit('<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="60">'
        . '<title>Đang bảo trì – ' . $ten . '</title><style>body{font-family:system-ui,sans-serif;background:#fdf1f3;color:#3a1119;display:grid;place-items:center;min-height:100vh;margin:0}'
        . 'main{max-width:460px;padding:32px;text-align:center}</style></head><body><main><h1>Đang bảo trì</h1><p>' . $ten
        . ' đang được cập nhật phiên bản mới. Dữ liệu của bạn vẫn an toàn, vui lòng quay lại sau ít phút. Trang sẽ tự tải lại.</p></main></body></html>');
}
