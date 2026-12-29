<?php
// Gọi Azure Resource Manager bằng danh tính của VM quản trị (không có mật khẩu Azure nào trong mã hoặc cấu hình).
// Mỗi khách có VM riêng (vm-<mã>) và MySQL Flexible Server riêng (songka-<mã>-<hậu tố>) trong nhóm tài nguyên rg-songka-khach.
final class AzureCloud implements Cloud
{
    private const ARM = 'https://management.azure.com';
    private const V_COMPUTE = '2024-07-01';
    private const V_MYSQL = '2024-12-30';
    // Mã lỗi thử lại cũng vô ích dù HTTP là 409
    private const PERMANENT = '/Quota|SkuNotAvailable|AllocationFailed|OperationNotAllowed|InvalidTemplate|PropertyChangeNotAllowed/i';

    /** @var callable(string,string,?array):array{int,array,array} */
    private $http;
    /** @var callable(int):mixed */
    private $sleep;

    /** $cfg: sub, rg, hau_to, kho, danh_tinh_id, danh_tinh_client, ssh_key */
    public function __construct(callable $http, private array $cfg, ?callable $sleep = null)
    {
        $this->http = $http;
        $this->sleep = $sleep ?? 'sleep';
    }

    public static function fromEnv(): self
    {
        $cfg = [];
        foreach (['sub' => 'AZ_SUB', 'rg' => 'AZ_RG', 'hau_to' => 'AZ_HAU_TO', 'kho' => 'AZ_KHO', 'danh_tinh_id' => 'AZ_DANH_TINH_ID', 'danh_tinh_client' => 'AZ_DANH_TINH_CLIENT', 'ssh_key' => 'AZ_SSH_KEY'] as $k => $e) {
            $cfg[$k] = env($e, '');
            if ($cfg[$k] === '') throw new RuntimeException("Thiếu cấu hình $e.");
        }
        return new self(new ArmHttp(), $cfg);
    }

    // ---- Tên tài nguyên ----
    private function rg(): string { return self::ARM . "/subscriptions/{$this->cfg['sub']}/resourceGroups/{$this->cfg['rg']}"; }
    private function loc(string $provider, array $k): string { return self::ARM . "/subscriptions/{$this->cfg['sub']}/providers/$provider/locations/" . rawurlencode($k['khu_vuc']); }
    private function dns(array $k): string { return "songka-{$k['ma']}-{$this->cfg['hau_to']}"; }
    private function fqdn(array $k): string { return $this->dns($k) . ".{$k['khu_vuc']}.cloudapp.azure.com"; }
    private function vm(string $ma): string { return $this->rg() . "/providers/Microsoft.Compute/virtualMachines/vm-$ma"; }
    private function db(array $k): string { return $this->rg() . '/providers/Microsoft.DBforMySQL/flexibleServers/' . $this->dns($k); }
    public function url(array $k): string { return 'https://' . $this->fqdn($k); }

    // ---- Gọi ARM ----
    /** Gọi API; lỗi tạm thời ném CloudRetry, lỗi khác ném RuntimeException với mã và thông báo của Azure. */
    private function call(string $m, string $url, ?array $body = null): array
    {
        [$code, $d, $h] = ($this->http)($m, $url, $body);
        if ($code >= 200 && $code < 300) return [$code, $d, $h];
        $msg = "Azure trả lỗi $code: " . self::errorText($d['error'] ?? []);
        $retry = $code === 0 || $code === 408 || $code === 409 || $code === 429 || $code >= 500;
        throw $retry && !preg_match(self::PERMANENT, $msg) ? new CloudRetry($msg) : new RuntimeException($msg);
    }

    /** Gom mã lỗi và thông báo, kể cả lỗi lồng bên trong của một lần triển khai. */
    private static function errorText(array $e, int $deep = 0): string
    {
        $t = trim(($e['code'] ?? '') . ' ' . (is_string($e['message'] ?? null) ? mb_substr($e['message'], 0, 600) : ''));
        if ($deep < 4) foreach (array_slice($e['details'] ?? [], 0, 3) as $x) if (is_array($x)) $t .= ' | ' . self::errorText($x, $deep + 1);
        return $t;
    }

    /** Mã thao tác từ tiêu đề trả về; null khi Azure đã làm xong ngay. */
    private static function op(array $r): ?string
    {
        [$code, , $h] = $r;
        if (!empty($h['azure-asyncoperation'])) return 's:' . $h['azure-asyncoperation'];
        if ($code === 202 && !empty($h['location'])) return 'l:' . $h['location'];
        return null;
    }

    private function vmState(string $ma): array
    {
        [, $d] = $this->call('GET', $this->vm($ma) . '?$expand=instanceView&api-version=' . self::V_COMPUTE);
        $p = '';
        foreach ($d['properties']['instanceView']['statuses'] ?? [] as $s) if (str_starts_with($s['code'] ?? '', 'PowerState/')) $p = substr($s['code'], 11);
        return ['power' => $p, 'prov' => $d['properties']['provisioningState'] ?? '', 'size' => $d['properties']['hardwareProfile']['vmSize'] ?? '', 'location' => $d['location'] ?? ''];
    }
    private function vmPost(string $ma, string $act): array { return $this->call('POST', $this->vm($ma) . "/$act?api-version=" . self::V_COMPUTE); }
    private function vmSize(string $ma, string $size): array { return $this->call('PATCH', $this->vm($ma) . '?api-version=' . self::V_COMPUTE, ['properties' => ['hardwareProfile' => ['vmSize' => $size]]]); }
    private function dbState(array $k): array { return $this->call('GET', $this->db($k) . '?api-version=' . self::V_MYSQL)[1]; }

    // ---- Tạo khách ----
    public function create(array $k, array $s): ?string
    {
        $v = release_current() ?? throw new RuntimeException('Chưa phát hành phiên bản nào: hãy chạy GitHub Actions trên nhánh main trước.');
        $gb = (int)(prices('luu_tru')[$k['luu_tru_ma']]['gb'] ?? 0);
        // Máy đã có (tạo lại sau lỗi) thì hạn mức đã tính cả máy đó
        try { $cur = $this->vmState($k['ma'])['size']; } catch (CloudRetry $e) { throw $e; } catch (RuntimeException) { $cur = null; }
        if ($cur !== $k['vm_ma'] && ($why = $this->vmLack($k, $k['vm_ma'], $cur) ?? $this->dbLack($k, $k['db_ma']))) throw new RuntimeException($why);
        $boot = $this->bootScript([
            'TENANT_CODE' => $k['ma'], 'APP_NAME' => $k['ten'], 'FQDN' => $this->fqdn($k), 'PHIEN_BAN' => $v,
            'DB_HOST' => $this->dns($k) . '.mysql.database.azure.com', 'DB_ADMIN_PASS' => $s['db_admin_pass'], 'DB_APP_PASS' => $s['db_app_pass'],
            'CONTROL_URL' => CONTROL_URL, 'CONTROL_TOKEN' => $s['token'], 'ADMIN_HASH_B64' => base64_encode($s['admin_hash']),
            'PULL_ACCOUNT' => $this->cfg['kho'], 'PULL_CLIENT_ID' => $this->cfg['danh_tinh_client'],
        ]);
        $p = ['ma' => $k['ma'], 'khuVuc' => $k['khu_vuc'], 'ten' => $this->dns($k), 'kichThuocVm' => $k['vm_ma'], 'mucDb' => $k['db_ma'], 'bacDb' => self::tier($k['db_ma']), 'dungLuongGb' => $gb,
            'matKhauDb' => $s['db_admin_pass'], 'khoaSsh' => $this->cfg['ssh_key'], 'danhTinhId' => $this->cfg['danh_tinh_id'], 'kichBan' => base64_encode($boot), 'lanChay' => time()];
        try {
            return self::op($this->call('PUT', $this->rg() . "/providers/Microsoft.Resources/deployments/tao-{$k['ma']}?api-version=2024-11-01",
                ['properties' => ['mode' => 'Incremental', 'template' => $this->template(), 'parameters' => array_map(fn($x) => ['value' => $x], $p)]]));
        } catch (RuntimeException $e) {
            // Azure có thể nhắc lại giá trị tham số trong thông báo lỗi
            throw new RuntimeException(str_replace([$s['token'], $s['db_admin_pass'], $s['db_app_pass'], $s['admin_hash'], $p['kichBan']], '***', $e->getMessage()));
        }
    }

    /** Giữ dạng đối tượng: đọc thành mảng thì khối rỗng {} bị gửi đi thành [] và Azure từ chối. */
    private function template(): object
    {
        $f = $this->cfg['mau'] ?? APP_ROOT . '/control/khach.json';
        if (!is_file($f)) { if (CLOUD === 'azure') throw new RuntimeException('Gói phát hành thiếu control/khach.json (biên dịch từ infra/khach.bicep).'); return new stdClass; }
        return json_decode(file_get_contents($f), false, 512, JSON_THROW_ON_ERROR);
    }

    /** Script khởi tạo: biến môi trường + script cài đặt. Bí mật không được ghi thành tệp trên máy khách. */
    private function bootScript(array $vars): string
    {
        $vars['LIB_B64'] = base64_encode(file_get_contents(APP_ROOT . '/deploy/lib.sh'));
        $h = "#!/bin/sh\n";
        foreach ($vars as $n => $x) $h .= "export $n='" . str_replace("'", "'\\''", $x) . "'\n";
        $b = base64_encode(file_get_contents(APP_ROOT . '/deploy/caidat_khach.sh'));
        return $h . "echo '$b' | base64 -d > /root/caidat_khach.sh\nexec bash /root/caidat_khach.sh\n";
    }

    // ---- Nâng cấp ----
    public function resizeVm(array $k, string $ma): ?string
    {
        $s = $this->vmState($k['ma']);
        if ($s['size'] === $ma && $s['power'] === 'running') return null;
        if ($s['size'] !== $ma && ($why = $this->vmLack($k, $ma, $s['size']))) throw new RuntimeException($why);
        return "vm:{$k['ma']}:$ma:{$s['size']}";
    }

    /**
     * Một bước đổi cỡ máy, suy ra từ trạng thái thật của máy: đang chạy -> tắt hẳn -> đổi cỡ -> bật lại.
     * Tắt hẳn trước để Azure được chọn cụm máy khác có mức mới. Không bật được mức mới thì trả về mức cũ.
     */
    private function stepVm(string $ma, string $new, string $old): bool
    {
        $s = $this->vmState($ma);
        if ($s['size'] === $new) {
            if ($s['power'] === 'running' && $s['prov'] === 'Succeeded') return true;
            if ($s['prov'] === 'Failed' && $s['power'] !== 'running') {
                if ($new === $old) throw new RuntimeException('Azure không bật lại được máy.');
                $this->wait($this->vmSize($ma, $old));
                $this->vmPost($ma, 'start');
                throw new RuntimeException("Azure tạm hết máy mức $new ở khu vực này; đã trả về mức cũ.");
            }
            if (in_array($s['power'], ['deallocated', 'stopped'], true) && $s['prov'] === 'Succeeded') $this->vmPost($ma, 'start');
            return false;
        }
        if (in_array($s['prov'], ['Updating', 'Creating'], true) || in_array($s['power'], ['starting', 'stopping', 'deallocating'], true)) return false;
        if ($s['power'] !== 'deallocated') { $this->vmPost($ma, 'deallocate'); return false; }
        try {
            $this->vmSize($ma, $new);
        } catch (CloudRetry $e) {
            throw $e;
        } catch (RuntimeException $e) {
            $this->vmPost($ma, 'start');
            throw new RuntimeException('Không đổi được mức máy, đã bật lại mức cũ. ' . $e->getMessage());
        }
        return false;
    }

    /** Chờ ngắn (tối đa khoảng 1 phút) cho một thao tác nhỏ xong. */
    private function wait(array $r): void
    {
        $op = self::op($r);
        for ($i = 0; $op !== null && $i < 12 && !$this->poll($op); $i++) ($this->sleep)(5);
    }

    private static function tier(string $ma): string { return str_starts_with($ma, 'Standard_B') ? 'Burstable' : (str_starts_with($ma, 'Standard_E') ? 'MemoryOptimized' : 'GeneralPurpose'); }

    public function resizeDb(array $k, string $ma): ?string
    {
        if (($this->dbState($k)['sku']['name'] ?? '') === $ma) return null;
        return self::op($this->call('PATCH', $this->db($k) . '?api-version=' . self::V_MYSQL, ['sku' => ['name' => $ma, 'tier' => self::tier($ma)]]));
    }

    public function growStorage(array $k, int $gb): ?string
    {
        $cur = (int)($this->dbState($k)['properties']['storage']['storageSizeGB'] ?? 0);
        if ($gb < $cur) throw new RuntimeException("Dung lượng đang là $cur GB; Azure không cho giảm.");
        if ($gb === $cur) return null;
        return self::op($this->call('PATCH', $this->db($k) . '?api-version=' . self::V_MYSQL, ['properties' => ['storage' => ['storageSizeGB' => $gb, 'autoGrow' => 'Disabled']]]));
    }

    // ---- Tạm khóa, mở lại ----
    public function suspend(array $k): ?string { return $this->powerBoth($k, 'deallocate', 'stop', ['Stopped', 'Stopping']); }
    public function resume(array $k): ?string { return $this->powerBoth($k, 'start', 'start', ['Ready', 'Starting']); }

    private function powerBoth(array $k, string $vm, string $db, array $skip): ?string
    {
        $ops = [];
        if (!in_array($this->dbState($k)['properties']['state'] ?? '', $skip, true)) $ops[] = self::op($this->call('POST', $this->db($k) . "/$db?api-version=" . self::V_MYSQL));
        $ops[] = self::op($this->vmPost($k['ma'], $vm));
        return implode("\n", array_filter($ops)) ?: null;
    }

    // ---- Xóa khách ngừng thuê ----
    public function destroy(array $k): ?string { return "xoa:{$k['ma']}"; }

    /** Xóa theo từng lớp phụ thuộc; true khi không còn tài nguyên nào của khách. Chạy lại nhiều lần vẫn an toàn. */
    private function stepDestroy(string $ma): bool
    {
        if (!preg_match('/^[a-z][a-z0-9]{1,19}$/', $ma)) throw new RuntimeException('Mã khách không hợp lệ.');
        $net = '/providers/Microsoft.Network'; $zone = $this->dns(['ma' => $ma]) . '.private.mysql.database.azure.com';
        $vmv = '?api-version=' . self::V_COMPUTE; $netv = '?api-version=2024-05-01'; $dnsv = '?api-version=2020-06-01';
        $layers = [
            [$this->vm($ma) . $vmv, $this->db(['ma' => $ma]) . '?api-version=' . self::V_MYSQL],
            [$this->rg() . "$net/networkInterfaces/nic-$ma$netv", $this->rg() . "/providers/Microsoft.Compute/disks/dia-$ma?api-version=2024-03-02", $this->rg() . "$net/privateDnsZones/$zone/virtualNetworkLinks/vnet-$ma$dnsv"],
            [$this->rg() . "$net/publicIPAddresses/ip-$ma$netv", $this->rg() . "$net/privateDnsZones/$zone$dnsv", $this->rg() . "$net/virtualNetworks/vnet-$ma$netv"],
            [$this->rg() . "$net/networkSecurityGroups/nsg-$ma$netv"],
        ];
        foreach ($layers as $layer) {
            $left = false;
            foreach ($layer as $url) {
                [$code, $d] = ($this->http)('GET', $url, null);
                if ($code === 404) continue;
                if ($code < 200 || $code >= 300) throw new CloudRetry("Azure trả lỗi $code: " . self::errorText($d['error'] ?? []));
                $left = true;
                if (($d['properties']['provisioningState'] ?? '') === 'Deleting') continue;
                try {
                    $this->call('DELETE', $url);
                } catch (CloudRetry $e) {
                    throw $e;
                } catch (RuntimeException $e) {
                    // Tài nguyên lớp trước chưa nhả hẳn: chờ vòng sau
                    throw preg_match('/InUse|CannotDelete|NestedResource/i', $e->getMessage()) ? new CloudRetry($e->getMessage()) : $e;
                }
            }
            if ($left) return false;
        }
        return true;
    }

    // ---- Cập nhật phiên bản ----
    public function deploy(array $k, string $v): ?string
    {
        if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z.\-]{0,39}$/', $v)) throw new RuntimeException('Mã phiên bản không hợp lệ.');
        // Dòng ghi chú thời gian để Azure coi là lệnh mới và chạy lại khi thử lại cùng phiên bản
        $r = $this->call('PUT', $this->vm($k['ma']) . '/runCommands/capnhat?api-version=' . self::V_COMPUTE, ['location' => $k['khu_vuc'], 'properties' => [
            'source' => ['script' => '# ' . date('c') . "\nbash /opt/songka/current/deploy/capnhat.sh $v"], 'asyncExecution' => false, 'timeoutInSeconds' => 2400, 'treatFailureAsDeploymentFailure' => false]]);
        return 'rc:' . $k['ma'] . "\n" . self::op($r);
    }

    /** Kết quả script cập nhật: thành công khi mã thoát 0. */
    private function runDone(string $ma): bool
    {
        [, $d] = $this->call('GET', $this->vm($ma) . '/runCommands/capnhat?$expand=instanceView&api-version=' . self::V_COMPUTE);
        $i = $d['properties']['instanceView'] ?? [];
        $st = $i['executionState'] ?? 'Unknown';
        if (in_array($st, ['Pending', 'Running', 'Unknown'], true)) return false;
        if ($st === 'Succeeded' && (int)($i['exitCode'] ?? 0) === 0) return true;
        throw new RuntimeException("Script cập nhật lỗi ($st, mã " . ($i['exitCode'] ?? '?') . '): ' . mb_substr(trim((string)($i['error'] ?? '')), -800));
    }

    // ---- Hỏi tiến độ ----
    public function poll(string $op): bool
    {
        if (str_starts_with($op, 'xoa:')) return $this->stepDestroy(substr($op, 4));
        if (str_starts_with($op, 'vm:')) return $this->stepVm(...array_slice(explode(':', $op), 1, 3));
        if (str_starts_with($op, 'rc:')) {
            [$rc, $rest] = explode("\n", $op, 2) + [1 => ''];
            return ($rest === '' || $this->poll($rest)) && $this->runDone(substr($rc, 3));
        }
        $done = true;
        foreach (explode("\n", $op) as $x) {
            [$t, $url] = [substr($x, 0, 2), substr($x, 2)];
            // Token chỉ được gửi tới Azure
            if (!str_starts_with($url, self::ARM . '/')) throw new RuntimeException('Mã thao tác không hợp lệ.');
            [$code, $d] = $this->call('GET', $url);
            if ($t === 'l:') { $done = $done && $code !== 202; continue; }
            $st = $d['status'] ?? '';
            if (in_array($st, ['Failed', 'Canceled'], true)) throw new RuntimeException("Azure báo $st: " . self::errorText($d['error'] ?? []));
            $done = $done && $st === 'Succeeded';
        }
        return $done;
    }

    // ---- Hạn mức ----
    public function capacity(array $k, string $loai, string $ma): ?string
    {
        return match ($loai) { 'vm' => $this->vmLack($k, $ma, $k['vm_ma']), 'db' => $this->dbLack($k, $ma), default => null };
    }

    /** Lý do không chuyển được từ mức $old (null: máy mới) sang $ma, hoặc null nếu được. */
    private function vmLack(array $k, string $ma, ?string $old): ?string
    {
        [, $d] = $this->call('GET', self::ARM . "/subscriptions/{$this->cfg['sub']}/providers/Microsoft.Compute/skus?api-version=2021-07-01&\$filter=" . rawurlencode("location eq '{$k['khu_vuc']}'"));
        $sku = [];
        foreach ($d['value'] ?? [] as $x) if (($x['resourceType'] ?? '') === 'virtualMachines' && in_array($x['name'], [$ma, $old], true)) $sku[$x['name']] = $x;
        $blocked = fn($x) => array_filter($x['restrictions'] ?? [], fn($r) => ($r['type'] ?? '') === 'Location');
        if (!isset($sku[$ma]) || $blocked($sku[$ma])) return "Mức máy này hiện không có ở khu vực {$k['khu_vuc']}.";
        $cpu = function (?array $x) { foreach ($x['capabilities'] ?? [] as $c) if ($c['name'] === 'vCPUs') return (int)$c['value']; return 0; };
        $was = $sku[$old ?? ''] ?? null;
        [, $u] = $this->call('GET', $this->loc('Microsoft.Compute', $k) . '/usages?api-version=' . self::V_COMPUTE);
        foreach ($u['value'] ?? [] as $x) {
            $n = $x['name']['value'] ?? '';
            if ($n !== 'cores' && strcasecmp($n, $sku[$ma]['family']) !== 0) continue;
            $free = (int)$x['limit'] - (int)$x['currentValue'];
            // Vẫn trong cùng hạn mức thì phần vCPU của mức cũ được trả lại
            $need = $cpu($sku[$ma]) - ($was && ($n === 'cores' || strcasecmp($was['family'], $n) === 0) ? $cpu($was) : 0);
            if ($need > $free) return "Khu vực {$k['khu_vuc']} chỉ còn $free vCPU trong hạn mức, cần thêm $need. Vui lòng liên hệ nhà cung cấp.";
        }
        return null;
    }

    private function dbLack(array $k, string $ma): ?string
    {
        [, $d] = $this->call('GET', $this->loc('Microsoft.DBforMySQL', $k) . '/capabilitySets/default?api-version=' . self::V_MYSQL);
        foreach ($d['properties']['supportedFlexibleServerEditions'] ?? [] as $e) if (in_array($ma, array_column($e['supportedSkus'] ?? [], 'name'), true)) return null;
        return "Mức database này hiện không có ở khu vực {$k['khu_vuc']}.";
    }

    // ---- Số liệu ----
    public function metrics(array $k): array
    {
        $vm = $this->metric($this->vm($k['ma']), ['Percentage CPU', 'Available Memory Percentage']);
        $db = $this->metric($this->db($k), ['cpu_percent', 'memory_percent', 'storage_percent']);
        $free = $vm['Available Memory Percentage'] ?? null;
        return ['vm_cpu' => $vm['Percentage CPU'] ?? null, 'vm_ram' => $free === null ? null : round(100 - $free, 1),
            'db_cpu' => $db['cpu_percent'] ?? null, 'db_ram' => $db['memory_percent'] ?? null, 'db_luu_tru' => $db['storage_percent'] ?? null];
    }

    /** Giá trị trung bình 5 phút mới nhất của từng chỉ số trong 30 phút gần đây. */
    private function metric(string $res, array $names): array
    {
        $span = gmdate('Y-m-d\TH:i:s\Z', time() - 1800) . '/' . gmdate('Y-m-d\TH:i:s\Z');
        [, $d] = $this->call('GET', "$res/providers/Microsoft.Insights/metrics?api-version=2023-10-01&interval=PT5M&aggregation=Average&timespan=" . rawurlencode($span) . '&metricnames=' . rawurlencode(implode(',', $names)));
        $r = [];
        foreach ($d['value'] ?? [] as $m) foreach ($m['timeseries'][0]['data'] ?? [] as $p) if (isset($p['average'])) $r[$m['name']['value']] = round((float)$p['average'], 1);
        return $r;
    }
}

/** HTTP thật tới ARM; token lấy từ danh tính của VM, giữ trong bộ nhớ và làm mới trước khi hết hạn. */
final class ArmHttp
{
    private string $token = '';
    private int $until = 0;

    private function token(): string
    {
        if ($this->token !== '' && time() < $this->until) return $this->token;
        $c = curl_init('http://169.254.169.254/metadata/identity/oauth2/token?api-version=2018-02-01&resource=' . rawurlencode('https://management.azure.com/'));
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Metadata: true'], CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '']);
        $d = json_decode((string)curl_exec($c), true);
        if (empty($d['access_token'])) throw new CloudRetry('Không lấy được danh tính Azure của máy quản trị.');
        $this->until = min(time() + 1800, (int)$d['expires_on'] - 300);
        return $this->token = $d['access_token'];
    }

    public function __invoke(string $m, string $url, ?array $body): array
    {
        $h = [];
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token(), 'Content-Type: application/json'],
            CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$h) { if (str_contains($line, ':')) { [$n, $v] = explode(':', $line, 2); $h[strtolower(trim($n))] = trim($v); } return strlen($line); }]);
        // POST không có nội dung vẫn phải có Content-Length: 0
        if ($m !== 'GET') curl_setopt($c, CURLOPT_POSTFIELDS, $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $r = curl_exec($c);
        if ($r === false) throw new CloudRetry('Không kết nối được Azure: ' . curl_error($c));
        $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        if ($code === 401) $this->until = 0;
        return [$code, json_decode((string)$r, true) ?: [], $h];
    }
}
