<?php
// Đọc cấu hình từ biến môi trường hoặc tệp KEY=VALUE đặt ngoài mã nguồn (mỗi máy chủ khách một tệp).

/** Nạp tệp môi trường nếu có. Biến môi trường thật của hệ thống được ưu tiên hơn tệp. */
function env_load(string $file): void
{
    $GLOBALS['_env'] ??= [];
    if (!is_file($file) || !is_readable($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (strlen($v) >= 2 && $v[0] === $v[-1] && ($v[0] === '"' || $v[0] === "'")) $v = substr($v, 1, -1);
        $GLOBALS['_env'][$k] = $v;
    }
}

/** Giá trị cấu hình; chưa đặt hoặc để trống thì lấy mặc định. */
function env(string $key, ?string $default = null): ?string
{
    $v = getenv($key);
    if ($v === false || $v === '') $v = $GLOBALS['_env'][$key] ?? '';
    return $v === '' ? $default : $v;
}
