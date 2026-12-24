# Xem thử SaaS ngay trên máy với MySQL của XAMPP: web quản trị + 2 khách, mỗi khách một database riêng.
#   powershell -ExecutionPolicy Bypass -File tools\xemthu.ps1
# Chỉ tạo database songka_xemthu và songka_xemthu_kh_*, không đụng database khác. Đóng cửa sổ hoặc Ctrl+C để dừng.
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
$goc = Split-Path $PSScriptRoot
$php = if ($env:XAMPP_DIR) { "$env:XAMPP_DIR\php\php.exe" } else { 'C:\xampp\php\php.exe' }
if (-not (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue)) { throw 'Hãy bật MySQL trong XAMPP Control Panel trước.' }
$du = "$goc\var\xemthu"; New-Item -ItemType Directory -Force $du | Out-Null
$env = "$du\quantri.env"
if (-not (Test-Path $env)) {
    $nd = "CLOUD=local`nDB_NAME=songka_xemthu`nDB_USER=root`nDB_PASS=`nDB_PREFIX=songka_xemthu_kh_`nDATA_DIR=$($du -replace '\\','/')`nCONTROL_URL=http://localhost:8100`nNGAN_HANG_BIN=970436`nNGAN_HANG_STK=0000000000`nNGAN_HANG_TEN=TAI KHOAN THU`n"
    [IO.File]::WriteAllText($env, $nd)
}
$env:SONGKA_ENV_FILE = $env
& $php "$goc\control\bin\migrate.php" --tao-csdl
if ($LASTEXITCODE) { throw 'Không tạo được database.' }
$con = @()
function Bat($cong, $thumuc, $tep) {
    $env:SONGKA_ENV_FILE = $tep; $env:PHP_CLI_SERVER_WORKERS = $null
    Start-Process $php -ArgumentList '-S', "localhost:$cong", '-t', "`"$thumuc`"", "`"$goc\tools\router.php`"" -PassThru -WindowStyle Hidden -RedirectStandardError "$du\web$cong.log"
}
try {
    $con += Bat 8100 "$goc\control" $env
    Write-Host "`nWeb quản trị: http://localhost:8100"
    Write-Host 'Chưa có tài khoản thì mở cửa sổ khác, chạy:'
    Write-Host "  `$env:SONGKA_ENV_FILE='$env'; & '$php' '$goc\control\bin\tao_quan_tri.php' quantri"
    Write-Host 'Khách mới tạo sẽ tự có web ở cổng 8101, 8102... trong vài giây. Ctrl+C để dừng.'
    $dangChay = @{}
    while ($true) {
        $env:SONGKA_ENV_FILE = $env
        & $php "$goc\control\bin\worker.php" --mot-vong
        foreach ($t in Get-ChildItem "$du\khach\*\app.env" -ErrorAction SilentlyContinue) {
            $ma = $t.Directory.Name
            $env:SONGKA_ENV_FILE = $env
            if (-not $dangChay[$ma]) {
                $url = & $php -r 'require $argv[1]; require APP_ROOT.\"/includes/db.php\"; echo q_val(\"SELECT url FROM khach WHERE ma = ?\", [$argv[2]]);' "$goc\control\config.php" $ma
                if ($url -notmatch ':(\d+)$') { continue }
                $con += Bat ([int]$Matches[1]) $goc $t.FullName
                $dangChay[$ma] = $true
                Write-Host "Khách $ma : $url"
            }
            $env:SONGKA_ENV_FILE = $t.FullName
            & $php "$goc\tools\nhiptim.php"
        }
        Start-Sleep 5
    }
} finally {
    $con | Where-Object { $_ -and -not $_.HasExited } | ForEach-Object { Stop-Process -Id $_.Id -Force }
}
