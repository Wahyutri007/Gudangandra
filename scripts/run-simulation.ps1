param([string]$Php = '')
$ErrorActionPreference = 'Stop'
$simProject = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
if (!$Php) { $Php = (Get-Command php -ErrorAction Stop).Source }
$simLockPath = Join-Path $simProject 'storage/framework/simulation-service.lock'
try { $simLock = [IO.File]::Open($simLockPath, [IO.FileMode]::OpenOrCreate, [IO.FileAccess]::ReadWrite, [IO.FileShare]::None) }
catch [IO.IOException] { exit 0 }
try {
    $env:DB_DATABASE = 'gudangandra_simulation'
    $env:DB_CONNECTION = 'mysql'
    $env:DB_URL = ''
    $env:APP_CONFIG_CACHE = Join-Path $simProject ('storage/framework/simulation-config-' + [Guid]::NewGuid().ToString('N') + '.php')
    $env:WAREHOUSE_SIMULATION = 'true'
    $env:APP_URL = 'http://127.0.0.1:8014'
    $env:SESSION_COOKIE = 'gudangandra_simulation_session'
    Set-Location -LiteralPath $simProject
    & $Php scripts/check-simulation-connection.php
    if ($LASTEXITCODE -ne 0) { throw 'Koneksi simulasi tidak terisolasi; situs tidak dijalankan.' }
    if (Get-NetTCPConnection -LocalPort 8014 -State Listen -ErrorAction SilentlyContinue) { throw 'Port 8014 sudah dipakai. Tidak ada proses lain yang dihentikan.' }
    $simServer = Start-Process -FilePath $Php -ArgumentList 'artisan serve --host=127.0.0.1 --port=8014 --no-reload' -WorkingDirectory $simProject -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $simProject 'storage/logs/simulation-web.log') -RedirectStandardError (Join-Path $simProject 'storage/logs/simulation-web-error.log')
    $simLog = Join-Path $simProject 'storage/logs/simulation-scheduler.log'
    while (!$simServer.HasExited) {
        if ((Test-Path -LiteralPath $simLog) -and (Get-Item -LiteralPath $simLog).Length -gt 5242880) { Move-Item -LiteralPath $simLog -Destination ($simLog + '.previous') -Force }
        & $Php artisan schedule:run --no-interaction 2>&1 | Out-File -LiteralPath $simLog -Append -Encoding utf8
        $simNow = Get-Date
        $simNext = $simNow.AddMinutes(1).AddSeconds(-$simNow.Second).AddMilliseconds(-$simNow.Millisecond)
        Start-Sleep -Milliseconds ([Math]::Max(250, [int]($simNext - $simNow).TotalMilliseconds))
        $simServer.Refresh()
    }
} finally { $simLock.Dispose() }
