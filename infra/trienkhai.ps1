# Tạo nền tảng SaaS trên Azure (bước 1 trong docs/TRIEN_KHAI_AZURE.md). Hỏi mật khẩu và tài khoản nhận tiền, không ghi ra tệp.
#   powershell -ExecutionPolicy Bypass -File infra\trienkhai.ps1          tạo thật (tính tiền theo giờ)
#   powershell -ExecutionPolicy Bypass -File infra\trienkhai.ps1 -XemTruoc    chỉ xem trước, không tạo gì
param([string]$Kho = 'VictorX6996/Web-app-quan-ly-hoc-sinh', [string]$KhuVuc = 'malaysiawest', [string]$GithubSubject = '', [switch]$XemTruoc)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
$az = "$env:ProgramFiles\Microsoft SDKs\Azure\CLI2\wbin\az.cmd"
if (-not (Test-Path $az)) { $az = (Get-Command az).Source }
function Doc-MatKhau($hoi) { (New-Object Net.NetworkCredential('', (Read-Host $hoi -AsSecureString))).Password }
try {
    if ($XemTruoc) { $env:SK_MATKHAU = 'Xem-' + [guid]::NewGuid().ToString('N') }
    else {
        while ($true) {
            $a = Doc-MatKhau 'Đặt mật khẩu cho tài khoản quantri (ít nhất 12 ký tự)'
            if ($a.Length -lt 12) { Write-Host 'Ngắn quá, cần ít nhất 12 ký tự.'; continue }
            if ($a -cne (Doc-MatKhau 'Nhập lại mật khẩu')) { Write-Host 'Hai lần nhập không giống nhau.'; continue }
            break
        }
        $env:SK_MATKHAU = $a
    }
    $env:SK_BIN = '970436'; $env:SK_STK = '0000000000'; $env:SK_TEN = 'TAI KHOAN THU'
    if (-not $XemTruoc) {
        Write-Host "`nTài khoản nhận tiền hiện trong mã QR. Nhấn Enter ở câu đầu để dùng tài khoản giả khi demo."
        Write-Host 'Mã BIN: Vietcombank 970436, VietinBank 970415, BIDV 970418, Techcombank 970407, MB 970422, ACB 970416, Agribank 970405'
        do { $b = (Read-Host 'Mã BIN ngân hàng (6 số)').Trim() } while ($b -and $b -notmatch '^\d{6}$')
        if ($b) { $env:SK_BIN = $b; $env:SK_STK = (Read-Host 'Số tài khoản').Trim(); $env:SK_TEN = (Read-Host 'Tên chủ tài khoản, không dấu').Trim() }
    }
    # Azure bắt buộc có khóa SSH dù cổng SSH không mở
    $khoa = "$env:USERPROFILE\.ssh\songka"
    if ($XemTruoc -and -not (Test-Path "$khoa.pub")) { $khoa = Join-Path $env:TEMP ('songka_' + [guid]::NewGuid().ToString('N')) }
    if (-not (Test-Path "$khoa.pub")) {
        New-Item -ItemType Directory -Force (Split-Path $khoa) | Out-Null
        cmd /c "ssh-keygen -q -t rsa -b 3072 -N `"`" -f `"$khoa`""
        if ($LASTEXITCODE) { throw 'Không tạo được khóa SSH.' }
    }
    $env:SK_SSH = (Get-Content "$khoa.pub" -Raw).Trim(); $env:SK_KHO = $Kho; $env:SK_KHUVUC = $KhuVuc
    # GitHub ghi cả mã số chủ kho và mã số kho vào định danh OIDC. Kho riêng tư: truyền sẵn -GithubSubject
    if (-not $GithubSubject) {
        [Net.ServicePointManager]::SecurityProtocol = 'Tls12'
        try { $r = Invoke-RestMethod "https://api.github.com/repos/$Kho" } catch { throw "Không đọc được kho $Kho. Kho riêng tư thì thêm -GithubSubject 'repo:<chủ>@<mã số>/<tên>@<mã số>:environment:production'." }
        $GithubSubject = "repo:$($r.owner.login)@$($r.owner.id)/$($r.name)@$($r.id):environment:production"
    }
    $env:SK_SUBJECT = $GithubSubject
    $ErrorActionPreference = 'Continue'
    if ($XemTruoc) { & $az deployment sub what-if -l $KhuVuc -p "$PSScriptRoot\nentang.bicepparam" --result-format ResourceIdOnly; exit $LASTEXITCODE }
    Write-Host "`nĐang tạo, mất khoảng 10 phút. Đừng đóng cửa sổ này..."
    & $az deployment sub create -n songka-nentang -l $KhuVuc -p "$PSScriptRoot\nentang.bicepparam" --query properties.outputs.diaChiQuanTri.value -o tsv
    if ($LASTEXITCODE) { Write-Host 'CHƯA XONG: xem lỗi ở trên.'; exit 1 }
    Write-Host 'XONG: nền tảng đã được tạo.'
} finally {
    'SK_MATKHAU', 'SK_BIN', 'SK_STK', 'SK_TEN', 'SK_SSH', 'SK_KHO', 'SK_KHUVUC', 'SK_SUBJECT' | ForEach-Object { Remove-Item "env:$_" -ErrorAction SilentlyContinue }
    if ($XemTruoc -and $khoa -like "$env:TEMP*") { Remove-Item $khoa, "$khoa.pub" -ErrorAction SilentlyContinue }
}
