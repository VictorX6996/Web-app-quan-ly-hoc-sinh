# Xem tài khoản Azure dùng được khu vực và mức máy nào. Chỉ đọc, không tạo gì.
#   powershell -ExecutionPolicy Bypass -File infra\kiemtra.ps1
param([string[]]$KhuVuc = @('malaysiawest', 'eastasia', 'indonesiacentral', 'uaenorth', 'indiasouthcentral'))
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
$az = (Get-Command az -ErrorAction SilentlyContinue).Source
if (-not $az) { $az = "$env:ProgramFiles\Microsoft SDKs\Azure\CLI2\wbin\az.cmd" }
$t = & $az account get-access-token --resource https://management.azure.com/ -o json | ConvertFrom-Json
if (-not $t) { throw 'Chưa đăng nhập: chạy az login trước.' }
$goc = "https://management.azure.com/subscriptions/$($t.subscription)"
$mucVm = 'Standard_B1s', 'Standard_B2ats_v2', 'Standard_B2als_v2', 'Standard_B2as_v2', 'Standard_B4as_v2'
[Net.ServicePointManager]::SecurityProtocol = 'Tls12'
[Net.ServicePointManager]::DefaultConnectionLimit = 20
Add-Type -AssemblyName System.Net.Http
$http = New-Object Net.Http.HttpClient
$http.Timeout = [TimeSpan]::FromSeconds(25)
$http.DefaultRequestHeaders.Add('Authorization', "Bearer $($t.accessToken)")
# Gửi mọi yêu cầu cùng lúc rồi mới đọc, để không phải chờ từng khu vực
$goi = @{}; $dc = @{}
foreach ($k in $KhuVuc) {
    $dc["$k/u"] = "$goc/providers/Microsoft.Compute/locations/$k/usages?api-version=2024-07-01"
    $dc["$k/s"] = "$goc/providers/Microsoft.Compute/skus?api-version=2021-07-01&`$filter=location eq '$k'"
    $dc["$k/m"] = "$goc/providers/Microsoft.DBforMySQL/locations/$k/capabilitySets/default?api-version=2024-12-30"
}
foreach ($x in $dc.Keys) { $goi[$x] = $http.GetStringAsync($dc[$x]) }
# Yêu cầu nào hết giờ thì hỏi lại một lần
function Doc($ten) {
    try { return $goi[$ten].GetAwaiter().GetResult() | ConvertFrom-Json } catch { }
    try { $http.GetStringAsync($dc[$ten]).GetAwaiter().GetResult() | ConvertFrom-Json } catch { $null }
}
$kq = foreach ($k in $KhuVuc) {
    $u = Doc "$k/u"; $s = Doc "$k/s"; $m = Doc "$k/m"
    $c = $u.value | Where-Object { $_.name.value -eq 'cores' }
    $mo = $s.value | Where-Object { $_.resourceType -eq 'virtualMachines' -and $mucVm -contains $_.name -and -not ($_.restrictions | Where-Object type -eq 'Location') } | ForEach-Object name
    $db = $m.properties.supportedFlexibleServerEditions.supportedSkus.name | Where-Object { $_ -in 'Standard_B1ms', 'Standard_B2s', 'Standard_B2ms' }
    [pscustomobject]@{
        'Khu vực'   = $k
        'vCPU còn'  = if ($c) { "$($c.limit - $c.currentValue)/$($c.limit)" } else { 'không đọc được' }
        'Mức VM'    = if ($s) { (($mo | Sort-Object -Unique) -replace 'Standard_') -join ', ' } else { 'không đọc được' }
        'Mức MySQL' = if ($m) { ($db -replace 'Standard_') -join ', ' } else { 'không đọc được' }
    }
}
$kq | Select-Object 'Khu vực', 'vCPU còn', 'Mức VM', 'Mức MySQL' | Format-Table -AutoSize -Wrap | Out-String -Width 200
$dung = @($kq | Where-Object { $_.'Mức VM' -match 'B2ats_v2' -and $_.'Mức MySQL' -match 'B1ms' } | ForEach-Object 'Khu vực')
if ($dung.Count) { "Đề xuất: trang quản trị $($dung[0]); khách 1 $($dung[1 % $dung.Count]); khách 2 $($dung[2 % $dung.Count])" } else { 'Không khu vực nào có đủ B2ats_v2 và MySQL B1ms.' }
