<?php
// AzureCloud với Azure giả: kiểm tra nội dung yêu cầu gửi đi, cách xử lý lỗi và máy trạng thái đổi cỡ máy.
require __DIR__ . '/control_lib.php';
control_boot('az');
require_once APP_ROOT . '/control/lib/cloud_azure.php';

/** Azure giả: một VM, một MySQL; trả lời đúng dạng ARM. */
final class FakeArm
{
    public array $log = []; public string $size = 'Standard_B2ats_v2'; public string $power = 'running'; public string $prov = 'Succeeded';
    public array $db = ['sku' => 'Standard_B1ms', 'gb' => 20, 'state' => 'Ready']; public array $err = []; public int $cores = 2; public ?string $allocFail = null;
    public array $run = ['executionState' => 'Succeeded', 'exitCode' => 0, 'output' => 'ok', 'error' => '']; public string $op = 'Succeeded';
    public function __invoke(string $m, string $url, ?array $b): array
    {
        $this->log[] = [$m, $url, $b];
        foreach ($this->err as $k => $e) if (str_contains("$m $url", $k)) return [$e[0], ['error' => ['code' => $e[1], 'message' => $e[2]]], []];
        $async = [202, [], ['azure-asyncoperation' => 'https://management.azure.com/op/1']];
        if (str_contains($url, '/op/1')) return [200, ['status' => $this->op, 'error' => ['code' => 'DeploymentFailed', 'message' => 'Hỏng', 'details' => [['code' => 'QuotaExceeded', 'message' => 'hết hạn mức']]]], []];
        if (str_contains($url, '/usages?')) return [200, ['value' => [['name' => ['value' => 'cores'], 'currentValue' => $this->cores, 'limit' => 6], ['name' => ['value' => 'standardBasv2Family'], 'currentValue' => $this->cores, 'limit' => 10]]], []];
        if (str_contains($url, '/skus?')) return [200, ['value' => array_map(fn($n, $v, $r) => ['resourceType' => 'virtualMachines', 'name' => $n, 'family' => 'standardBasv2Family', 'capabilities' => [['name' => 'vCPUs', 'value' => (string)$v]], 'restrictions' => $r],
            ['Standard_B2ats_v2', 'Standard_B2als_v2', 'Standard_B4as_v2', 'Standard_B1s'], [2, 2, 4, 1], [[], [], [], [['type' => 'Location', 'reasonCode' => 'NotAvailableForSubscription']]])], []];
        if (str_contains($url, '/capabilitySets/')) return [200, ['properties' => ['supportedFlexibleServerEditions' => [['name' => 'Burstable', 'supportedSkus' => [['name' => 'Standard_B1ms'], ['name' => 'Standard_B2s']]]]]], []];
        if (str_contains($url, '/metrics?')) return [200, ['value' => str_contains($url, 'virtualMachines')
            ? [['name' => ['value' => 'Percentage CPU'], 'timeseries' => [['data' => [['average' => 12.34], ['timeStamp' => 'x']]]]], ['name' => ['value' => 'Available Memory Percentage'], 'timeseries' => [['data' => [['average' => 30.0]]]]]]
            : [['name' => ['value' => 'cpu_percent'], 'timeseries' => [['data' => [['average' => 5.0]]]]], ['name' => ['value' => 'memory_percent'], 'timeseries' => []], ['name' => ['value' => 'storage_percent'], 'timeseries' => [['data' => [['average' => 81.0]]]]]]], []];
        if (str_contains($url, '/runCommands/')) return $m === 'PUT' ? $async : [200, ['properties' => ['instanceView' => $this->run]], []];
        if (str_contains($url, '/flexibleServers/')) {
            if ($m === 'GET') return [200, ['sku' => ['name' => $this->db['sku']], 'properties' => ['state' => $this->db['state'], 'storage' => ['storageSizeGB' => $this->db['gb']]]], []];
            return $async;
        }
        if (str_contains($url, '/deallocate?')) { $this->power = 'deallocated'; return $async; }
        if (str_contains($url, '/start?')) { if ($this->allocFail === $this->size) { $this->prov = 'Failed'; return $async; } $this->power = 'running'; $this->prov = 'Succeeded'; return $async; }
        if (str_contains($url, '/virtualMachines/')) {
            if ($m === 'PATCH') { $this->size = $b['properties']['hardwareProfile']['vmSize']; $this->prov = 'Succeeded'; }
            return [200, ['location' => 'eastasia', 'properties' => ['provisioningState' => $this->prov, 'hardwareProfile' => ['vmSize' => $this->size], 'instanceView' => ['statuses' => [['code' => 'ProvisioningState/succeeded'], ['code' => "PowerState/{$this->power}"]]]]], []];
        }
        return $async;
    }
    public function sent(string $m): array { return array_values(array_filter($this->log, fn($x) => $x[0] === $m)); }
}
$cfg = ['sub' => 'sub1', 'rg' => 'rg-songka-khach', 'hau_to' => 'abc123', 'kho' => 'khogoi', 'danh_tinh_id' => '/id/x', 'danh_tinh_client' => 'cli', 'ssh_key' => 'ssh-rsa AAA'];
$new = function () use ($cfg) { $f = new FakeArm; return [new AzureCloud($f, $cfg, fn() => null), $f]; };
$k = make_tenant('az1');
$drive = function (AzureCloud $c, ?string $op) { for ($i = 0; $i < 12 && $op !== null; $i++) if ($c->poll($op)) return $i; return $op === null ? 0 : -1; };
return [
    'đổi cỡ máy: tắt, đổi đúng vmSize, bật lại; chỉ đụng máy của khách đó' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); $op = $c->resizeVm($k, 'Standard_B2als_v2'); ok($drive($c, $op) > 0); eq('Standard_B2als_v2', $f->size); eq('running', $f->power);
        eq([['properties' => ['hardwareProfile' => ['vmSize' => 'Standard_B2als_v2']]]], array_column($f->sent('PATCH'), 2));
        foreach ($f->log as $x) if (str_contains($x[1], 'virtualMachines/')) has('/resourceGroups/rg-songka-khach/providers/Microsoft.Compute/virtualMachines/vm-az1', $x[1]);
        eq(null, $c->resizeVm($k, 'Standard_B2als_v2'), 'đúng mức rồi thì không tắt máy');
    },
    'mức mới không cấp phát được: trả máy về mức cũ và bật lại' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); $f->allocFail = 'Standard_B2als_v2'; $op = $c->resizeVm($k, 'Standard_B2als_v2');
        throws(RuntimeException::class, fn() => $drive($c, $op)); eq('Standard_B2ats_v2', $f->size); eq('running', $f->power);
    },
    'Azure từ chối lệnh đổi mức: máy được bật lại, tác vụ báo lỗi' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); $f->err['PATCH '] = [400, 'BadRequest', 'không được']; $op = $c->resizeVm($k, 'Standard_B2als_v2');
        throws(RuntimeException::class, fn() => $drive($c, $op)); eq('running', $f->power);
    },
    'dung lượng chỉ tăng, không cho giảm; tự tăng luôn tắt' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); throws(RuntimeException::class, fn() => $c->growStorage($k, 10)); eq(null, $c->growStorage($k, 20)); eq([], $f->sent('PATCH'));
        eq(0, $drive($c, $c->growStorage($k, 32))); eq(['properties' => ['storage' => ['storageSizeGB' => 32, 'autoGrow' => 'Disabled']]], $f->sent('PATCH')[0][2]);
    },
    'database: đúng mức và bậc; tạm khóa tắt cả hai máy, chạy lại không lỗi' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); $c->resizeDb($k, 'Standard_B2s'); eq(['sku' => ['name' => 'Standard_B2s', 'tier' => 'Burstable']], $f->sent('PATCH')[0][2]);
        [$c, $f] = $new(); eq(0, $drive($c, $c->suspend($k))); eq(2, count($f->sent('POST')));
        $f->db['state'] = 'Stopped'; $f->log = []; $c->suspend($k); eq(0, count(array_filter($f->sent('POST'), fn($x) => str_contains($x[1], 'flexibleServers'))));
    },
    'bận hoặc quá tải thì thử lại; hết hạn mức thì báo lỗi ngay' => function () use ($new, $k) {
        foreach ([[409, 'Conflict', CloudRetry::class], [429, 'TooManyRequests', CloudRetry::class], [503, 'x', CloudRetry::class], [409, 'QuotaExceeded', RuntimeException::class], [404, 'ResourceNotFound', RuntimeException::class]] as [$http, $code, $cls]) {
            [$c, $f] = $new(); $f->err['PATCH '] = [$http, $code, 'm'];
            try { $c->resizeDb($k, 'Standard_B2s'); ok(false, "$http phải lỗi"); } catch (RuntimeException $e) { eq($cls, get_class($e), "$http $code"); }
        }
    },
    'hạn mức: thiếu vCPU, mức bị khóa ở khu vực, mức MySQL không có đều bị chặn trước khi lập hóa đơn' => function () use ($new, $k) {
        [$c, $f] = $new(); eq(null, $c->capacity($k, 'vm', 'Standard_B2als_v2')); eq(null, $c->capacity($k, 'vm', 'Standard_B4as_v2')); eq(null, $c->capacity($k, 'db', 'Standard_B2s')); eq(null, $c->capacity($k, 'luu_tru', 'gb32'));
        $f->cores = 5; has('vCPU', $c->capacity($k, 'vm', 'Standard_B4as_v2')); ok($c->capacity($k, 'vm', 'Standard_B1s')); ok($c->capacity($k, 'vm', 'Standard_X')); ok($c->capacity($k, 'db', 'Standard_B2ms'));
    },
    'tạo khách: bí mật chỉ nằm trong tham số bảo mật, thông báo lỗi không lộ' => function () use ($new, $k) {
        $s = ['token' => str_repeat('a', 64), 'db_admin_pass' => 'Aa1quantri', 'db_app_pass' => 'Aa1ungdung', 'admin_hash' => '$2y$bam'];
        [$c, $f] = $new(); throws(RuntimeException::class, fn() => $c->create($k, $s), 'Chưa phát hành'); rollout_start('1.0');
        $f->op = 'Failed'; $op = $c->create($k, $s); $p = $f->sent('PUT')[0]; foreach (['Aa1quantri', 'Aa1ungdung', $s['token']] as $x) lacks($x, $op);
        $pr = $p[2]['properties']; eq('Incremental', $pr['mode']); eq('eastasia', $pr['parameters']['khuVuc']['value']); eq(20, $pr['parameters']['dungLuongGb']['value']);
        $boot = base64_decode($pr['parameters']['kichBan']['value']); has("export DB_APP_PASS='Aa1ungdung'", $boot); has("export PHIEN_BAN='1.0'", $boot); has('songka-az1-abc123.mysql.database.azure.com', $boot);
        foreach ($pr['template']->parameters ?? [] as $n => $d) if (in_array($n, ['kichBan', 'matKhauDb'], true)) eq('securestring', strtolower($d->type));
        try { $c->poll($op); ok(false); } catch (RuntimeException $e) { has('QuotaExceeded', $e->getMessage()); lacks('Aa1', $e->getMessage()); }
        [$c, $f] = $new(); $f->err['PUT '] = [400, 'InvalidTemplate', 'gia tri Aa1quantri sai']; try { $c->create($k, $s); ok(false); } catch (RuntimeException $e) { lacks('Aa1quantri', $e->getMessage()); }
        [$c, $f] = $new(); $f->cores = 5; $f->err['/vm-az1?$expand'] = [404, 'ResourceNotFound', 'chưa có']; throws(RuntimeException::class, fn() => $c->create($k, $s), 'vCPU'); eq([], $f->sent('PUT'));
    },
    'cập nhật phiên bản: chờ script xong và đọc mã thoát' => function () use ($new, $k, $drive) {
        [$c, $f] = $new(); eq(0, $drive($c, $c->deploy($k, '1.1'))); $s = $f->sent('PUT')[0]; has('/runCommands/capnhat?', $s[1]); has('capnhat.sh 1.1', $s[2]['properties']['source']['script']);
        sleep(1); $c->deploy($k, '1.1'); ok($f->sent('PUT')[1][2] !== $s[2], 'nội dung phải khác để Azure chạy lại');
        $f->run = ['executionState' => 'Failed', 'exitCode' => 1, 'output' => '', 'error' => 'quay về 1.0']; $op = $c->deploy($k, '1.2'); try { $c->poll($op); ok(false); } catch (RuntimeException $e) { has('quay về 1.0', $e->getMessage()); }
        throws(RuntimeException::class, fn() => $c->deploy($k, '1; rm -rf /'));
    },
    'số liệu: RAM đổi từ còn trống sang đã dùng; thiếu số liệu là null; không gửi token ra ngoài Azure' => function () use ($new, $k) {
        [$c] = $new(); eq(['vm_cpu' => 12.3, 'vm_ram' => 70.0, 'db_cpu' => 5.0, 'db_ram' => null, 'db_luu_tru' => 81.0], $c->metrics($k));
        throws(RuntimeException::class, fn() => $c->poll('s:https://xau.example/op'));
    },
    'mở lại khách đang ở bản cũ thì tự cập nhật lên bản hiện hành' => function () {
        $a = make_tenant('cu'); q("UPDATE khach SET trang_thai = 'tam_khoa', phien_ban = '0.9' WHERE id = ?", [$a['id']]); q("UPDATE phien_ban SET trang_thai = 'xong'");
        job_push($a['id'], 'mo_lai'); $c = new FakeCloud; for ($i = 0; $i < 6; $i++) jobs_tick($c); eq([['resume', 'cu', null], ['deploy', 'cu', '1.0']], $c->calls); eq('1.0', tenant_get($a['id'])['phien_ban']);
    },
    'mẫu hạ tầng gửi đi nguyên vẹn: khối rỗng {} không biến thành danh sách []' => function () use ($cfg, $k) {
        $mau = '{"parameters":{"ma":{"type":"string"}},"resources":[{"identity":{"userAssignedIdentities":{"[x]":{}}},"dependsOn":[]}],"outputs":{}}';
        file_put_contents(TMP . '/mau.json', $mau); $f = new FakeArm; $c = new AzureCloud($f, $cfg + ['mau' => TMP . '/mau.json'], fn() => null);
        $c->create($k, ['token' => str_repeat('a', 64), 'db_admin_pass' => 'Aa1x', 'db_app_pass' => 'Aa1y', 'admin_hash' => 'h']);
        eq($mau, json_encode($f->sent('PUT')[0][2]['properties']['template'], JSON_UNESCAPED_UNICODE));
    },
];
