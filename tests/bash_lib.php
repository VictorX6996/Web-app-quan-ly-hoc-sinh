<?php
// Chạy script bash trong test. Trên Windows, vài lệnh Linux còn thiếu (flock, liên kết tượng trưng) được thay bằng bản tương đương.
$bash = PHP_OS_FAMILY === 'Windows' ? 'C:/Program Files/Git/bin/bash.exe' : 'bash';
$shim = '';
if (PHP_OS_FAMILY === 'Windows') {
    // Junction của Windows thay cho liên kết tượng trưng (không cần quyền quản trị)
    mkdir($d = TMP . '/shim'); $shim = 'export PATH="$(cygpath ' . "'" . str_replace('\\', '/', realpath($d)) . "'" . '):$PATH"; ';
    file_put_contents("$d/flock", "#!/bin/bash\nexit 0\n");
    file_put_contents("$d/ln", "#!/bin/bash\n[ -L \"\$3\" ] && /usr/bin/rm -f \"\$3\"\nMSYS2_ARG_CONV_EXCL='*' cmd /c mklink /J \"\$(cygpath -w \"\$3\")\" \"\$(cygpath -w \"\$2\")\" >/dev/null\n");
    file_put_contents("$d/mv", "#!/bin/bash\nif [ \"\$1\" = -Tf ]; then [ -L \"\$3\" ] && /usr/bin/rm -f \"\$3\"; shift; exec /usr/bin/mv -T \"\$@\"; fi\nexec /usr/bin/mv \"\$@\"\n");
}
$sh = function (string $cmd, array $env = []) use ($bash, $shim) {
    $o = TMP . '/sh' . bin2hex(random_bytes(3));
    $p = proc_open([$bash, '-c', $shim . $cmd], [1 => ['file', $o, 'w'], 2 => ['redirect', 1]], $pp, ROOT, array_merge(getenv(), $env));
    return [proc_close($p), file_get_contents($o)];
};
/** Dựng máy khách giả: cài bản 1, trả về [thư mục, env, web]. */
$box = function (string $name) use ($sh): array {
    $db = fresh_db($name); $e = env_file($name, ['DB_NAME' => $db]); $tmp = str_replace('\\', '/', realpath(TMP)); $h = "$tmp/home_$name"; $d = "$tmp/dist_$name"; mkdir("$h/releases", 0777, true); mkdir($d);
    $port = (function () { $s = stream_socket_server('tcp://127.0.0.1:0'); $p = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s); return $p; })();
    $env = ['SONGKA_HOME' => $h, 'DATA_DIR' => "$tmp/$name", 'PULL_FROM' => $d, 'RUN_AS' => 'env', 'RELOAD' => 'true', 'PHP' => str_replace('\\', '/', PHP_BINARY), 'SONGKA_ENV_FILE' => $e, 'HEALTH' => "http://127.0.0.1:$port", 'HEALTH_WAIT' => '0.2', 'DRAIN' => '0', 'PULL_ENV' => '/khong/co'];
    $GLOBALS['release'] = $rel = function (string $v, array $files = []) use ($sh, $d) {
        // Đóng gói thật một lần, các bản sau chỉ đổi số phiên bản
        if (!is_dir($g = str_replace('\\', '/', realpath(TMP)) . '/goc')) { mkdir($g); $gv = '0.0.2-t' . getmypid(); [$c, $o] = $sh("bash deploy/dong_goi.sh $gv && mv dist/songka-$gv.tar.gz '$g/g.tar.gz' && rm -f dist/*$gv* && cd '$g' && tar -xzf g.tar.gz && rm g.tar.gz"); eq(0, $c, $o); }
        $files['VERSION'] = "$v\n";
        if ($files) {
            $x = "$d/x"; $sh("cp -R '$g' '$x'");
            foreach ($files as $f => $txt) file_put_contents("$x/$f", $txt);
            [$c, $o] = $sh("cd '$d' && tar -czf songka-$v.tar.gz -C x . && rm -rf x && sha256sum songka-$v.tar.gz > songka-$v.tar.gz.sha256"); eq(0, $c, $o);
        }
    };
    // Máy chủ PHP tìm lại đích của current ở mỗi yêu cầu, như Apache (php -S chỉ tìm một lần lúc bật)
    file_put_contents("$tmp/router_$name.php", '<?php clearstatcache(true); $f = realpath(' . var_export("$h/current", true) . ') . parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); if (!is_file($f)) { http_response_code(404); exit; } require $f;');
    $p = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'realpath_cache_size=0', '-S', "127.0.0.1:$port", "$tmp/router_$name.php"], [1 => ['file', "$tmp/web_$name.log", 'w'], 2 => ['redirect', 1]], $pp, null, array_merge(getenv(), $env));
    register_shutdown_function(fn() => proc_terminate($p));
    $rel('1.0'); [$c, $o] = $sh("bash deploy/capnhat.sh 1.0", $env); eq(0, $c, $o); load_seed($db);
    return [$h, $env, $db, $rel, $sh];
};
