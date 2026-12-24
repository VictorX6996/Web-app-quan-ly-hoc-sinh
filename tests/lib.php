<?php
// Hàm dùng chung cho test. Mỗi tệp tests/test_*.php trả về [tên => callable] và chạy trong tiến trình riêng.
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($msg, 0, $no, $file, $line);
});
const ROOT = __DIR__ . '/..';
define('TMP', str_replace('\\', '/', sys_get_temp_dir()) . '/songka_test_' . getmypid() . '_' . bin2hex(random_bytes(3)));
mkdir(TMP);

function ok(mixed $cond, string $msg = 'điều kiện sai'): void { if (!$cond) throw new Exception($msg); }
function eq(mixed $want, mixed $got, string $msg = ''): void
{
    if ($want !== $got) throw new Exception(trim("$msg muốn " . var_export($want, true) . ', nhận ' . mb_substr(var_export($got, true), 0, 1500)));
}
function has(string $needle, string $hay): void { if (!str_contains($hay, $needle)) throw new Exception("không thấy \"$needle\" trong: " . mb_substr(trim(strip_tags($hay)), 0, 1200)); }
function lacks(string $needle, string $hay): void { if (str_contains($hay, $needle)) throw new Exception("không được có \"$needle\""); }
function throws(string $class, callable $fn, string $has = ''): void
{
    try { $fn(); } catch (Throwable $e) { ok($e instanceof $class, 'sai loại lỗi: ' . $e::class . ' ' . $e->getMessage()); if ($has) has($has, $e->getMessage()); return; }
    throw new Exception("phải ném $class");
}

const DBH = ['host' => 'TEST_DB_HOST', 'port' => 'TEST_DB_PORT', 'user' => 'TEST_DB_USER', 'pass' => 'TEST_DB_PASS'];
function dbc(string $k): string { return (string)getenv(DBH[$k]); }
/** Kết nối quyền root tới máy chủ test. */
function root_pdo(?string $db = null, ?string $user = null, ?string $pass = null): PDO
{
    return new PDO('mysql:host=' . dbc('host') . ';port=' . dbc('port') . ($db ? ";dbname=$db" : '') . ';charset=utf8mb4', $user ?? dbc('user'), $pass ?? dbc('pass'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
/** Tạo database trống, xóa khi xong; trả về tên. */
function fresh_db(string $suffix): string
{
    $n = 'skt_' . getmypid() . "_$suffix";
    root_pdo()->exec("DROP DATABASE IF EXISTS `$n`; CREATE DATABASE `$n` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    register_shutdown_function(fn() => root_pdo()->exec("DROP DATABASE IF EXISTS `$n`"));
    return $n;
}
/** Tệp môi trường cho một khách thử; trả về đường dẫn. */
function env_file(string $name, array $vars): string
{
    $data = TMP . "/$name";
    @mkdir($data);
    $vars += ['SAAS_MODE' => '1', 'TENANT_CODE' => $name, 'APP_NAME' => "Trung tâm $name", 'DATA_DIR' => $data, 'APP_DEBUG' => '1',
        'DB_HOST' => dbc('host'), 'DB_PORT' => dbc('port'), 'DB_USER' => dbc('user'), 'DB_PASS' => dbc('pass')];
    $f = TMP . "/$name.env";
    file_put_contents($f, implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($vars), $vars)) . "\n");
    return $f;
}
/** Chạy lệnh PHP ở tiến trình khác. Trả về [mã thoát, đầu ra]. $what: đường dẫn tệp hoặc mã PHP bắt đầu bằng "<?php". */
function run_php(string $what, array $args = [], ?string $env = null): array
{
    if (str_starts_with($what, '<?php')) { $f = TMP . '/r' . bin2hex(random_bytes(4)) . '.php'; file_put_contents($f, $what); $what = $f; }
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=1', $what, ...$args], [1 => ['file', $o = TMP . '/o' . bin2hex(random_bytes(4)), 'w'], 2 => ['redirect', 1]], $pipes, ROOT,
        array_merge(getenv(), ['SONGKA_ENV_FILE' => $env ?? TMP . '/khong_co.env']));
    $code = proc_close($p);
    return [$code, (string)file_get_contents($o)];
}
/** Bật web thử bằng php -S; trả về địa chỉ gốc. */
function serve(string $env, string $app = 'khach'): string
{
    $s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1); fclose($s);
    $doc = $app === 'control' ? ROOT . '/control' : ROOT;
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $doc, ROOT . '/tools/router.php'], [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', TMP . "/s$port.log", 'w'], 2 => ['redirect', 1]], $pipes, ROOT,
        array_merge(getenv(), ['SONGKA_ENV_FILE' => $env, 'PHP_CLI_SERVER_WORKERS' => '1']));
    register_shutdown_function(function () use ($p) { proc_terminate($p); });
    for ($i = 0; $i < 100; $i++) { if ($c = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2)) { fclose($c); return "http://127.0.0.1:$port"; } usleep(50000); }
    throw new Exception('web thử không chạy: ' . file_get_contents(TMP . "/s$port.log"));
}
/** Trình duyệt nhỏ: giữ cookie, tự điền CSRF. */
final class Web
{
    private array $jar = [];
    public int $code = 0; public string $body = ''; public array $head = [];
    public function __construct(public string $base) {}
    public function go(string $method, string $path, array|string|null $data = null, array $headers = []): self
    {
        $c = curl_init(str_starts_with($path, 'http') ? $path : $this->base . '/' . ltrim($path, '/'));
        $this->head = [];
        if ($this->jar) $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->jar), $this->jar));
        curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($c, $l) { $this->head[] = trim($l); if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $l, $m)) $this->jar[$m[1]] = $m[2]; return strlen($l); }]);
        if ($data !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $data);
        $this->body = (string)curl_exec($c); $this->code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        return $this;
    }
    public function get(string $p, array $h = []): self { $this->go('GET', $p, null, $h); return $this->follow(); }
    public function post(string $p, array $d): self
    {
        if (!preg_match('/name="_csrf" value="([^"]+)"/', $this->body, $m)) { $this->get($p); preg_match('/name="_csrf" value="([^"]+)"/', $this->body, $m); }
        $multi = (bool)array_filter($d, fn($v) => $v instanceof CURLFile);
        $d['_csrf'] = $m[1] ?? '';
        $this->go('POST', $p, $multi ? $d : http_build_query($d)); return $this->follow();
    }
    private function follow(): self
    {
        for ($i = 0; $i < 5 && $this->code === 302; $i++) { $l = preg_grep('/^Location:/i', $this->head); $this->go('GET', trim(substr((string)end($l), 9))); }
        return $this;
    }
    public function login(string $u, string $p): self { return $this->post('login.php', ['username' => $u, 'password' => $p]); }
}
/** Nạp dữ liệu mẫu database/seed.sql (bỏ câu USE). */
function load_seed(string $db): void
{
    root_pdo($db)->exec("SET SESSION sql_mode='NO_ENGINE_SUBSTITUTION'; " . preg_replace('/^USE .*$/m', '', file_get_contents(ROOT . '/database/seed.sql')));
}
