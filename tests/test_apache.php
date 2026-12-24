<?php
// API chạy dưới Apache + mod_php như trên máy thật (php -S đưa sẵn Authorization nên không phát hiện được lỗi mất token).
require __DIR__ . '/control_lib.php';
$httpd = PHP_OS_FAMILY === 'Windows' ? (getenv('XAMPP_DIR') ?: 'C:/xampp') . '/apache/bin/httpd.exe' : '/usr/sbin/apache2';
$mod = PHP_OS_FAMILY === 'Windows' ? (getenv('XAMPP_DIR') ?: 'C:/xampp') . '/php/php8apache2_4.dll' : (glob('/usr/lib/apache2/modules/libphp*.so')[0] ?? '');
if (!is_file($httpd) || !is_file($mod)) return [];
$env = control_boot('ap');
return ['Apache: token đúng được nhận, sai bị từ chối' => function () use ($httpd, $mod, $env) {
    [$k, $tok] = tenant_create(['ma' => 'ap1', 'ten' => 'X', 'khu_vuc' => 'eastasia']);
    $s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
    $win = PHP_OS_FAMILY === 'Windows'; $md = $win ? dirname($httpd, 2) . '/modules' : '/usr/lib/apache2/modules'; $r = str_replace('\\', '/', ROOT); $t = str_replace('\\', '/', realpath(TMP));
    $c = "ServerRoot \"$t\"\nServerName 127.0.0.1\nListen 127.0.0.1:$port\nPidFile \"$t/ap.pid\"\nErrorLog \"$t/ap.log\"\n" . ($win ? "LoadFile \"" . dirname($mod) . "/php8ts.dll\"\n" : "LoadModule mpm_prefork_module $md/mod_mpm_prefork.so\n")
        . "LoadModule authz_core_module \"$md/mod_authz_core.so\"\nLoadModule env_module \"$md/mod_env.so\"\nLoadModule mime_module \"$md/mod_mime.so\"\nLoadModule php_module \"$mod\"\nTypesConfig " . ($win ? "\"$md/../conf/mime.types\"" : '/etc/mime.types') . "\n"
        . ($win ? "PHPIniDir \"" . dirname($mod) . "\"\n" : '') . "SetEnv SONGKA_ENV_FILE \"$env\"\nDocumentRoot \"$r/control\"\n<Directory \"$r/control\">\nAllowOverride None\nRequire all granted\n</Directory>\n<FilesMatch \\.php$>\nSetHandler application/x-httpd-php\n</FilesMatch>\n";
    file_put_contents("$t/ap.conf", $c);
    $p = proc_open([$httpd, ...($win ? [] : ['-X']), '-f', "$t/ap.conf"], [1 => ['file', "$t/ap.out", 'w'], 2 => ['redirect', 1]], $pp, null, array_merge(getenv(), ['SONGKA_ENV_FILE' => $env]));
    // Windows: httpd có tiến trình con, phải tắt cả cây tiến trình của chính nó
    register_shutdown_function(function () use ($p, $win) { $pid = proc_get_status($p)['pid']; $win ? exec("taskkill /F /T /PID $pid >NUL 2>&1") : proc_terminate($p); });
    for ($i = 0; $i < 100 && !($x = @fsockopen('127.0.0.1', $port, $a, $b, 0.2)); $i++) usleep(50000);
    $w = new Web("http://127.0.0.1:$port");
    $w->go('GET', 'api/trangthai.php', null, ["Authorization: Bearer $tok"]); eq(200, $w->code, $w->body . @file_get_contents("$t/ap.out") . @file_get_contents("$t/ap.log")); has('ap1', $w->body);
    $w->go('GET', 'api/trangthai.php', null, ['Authorization: Bearer ' . str_repeat('0', 64)]); eq(401, $w->code);
}];
