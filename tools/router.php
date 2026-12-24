<?php
// Bộ định tuyến cho `php -S` khi phát triển (Apache dùng .htaccess): chặn thư mục nội bộ, phục vụ /assets chung cho trang quản trị.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (preg_match('#^/(config|includes|database|uploads|backups|exports|control|tests|tools|infra|deploy|docs|var|lib|bin|migrations|\.)#', $path)) { http_response_code(403); exit('403'); }
if (str_starts_with($path, '/assets/') && !str_contains($path, '..')) {
    $f = dirname(__DIR__) . $path;
    if (!is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: ' . (['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml'][pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($f);
    exit;
}
return false;
