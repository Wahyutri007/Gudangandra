param([string]$Php = '')
$ErrorActionPreference = 'Stop'
$taskProject = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
if (!$Php) { $Php = (Get-Command php -ErrorAction Stop).Source }
$taskLockPath = Join-Path $taskProject 'storage/framework/scheduler-service.lock'
$taskLogPath = Join-Path $taskProject 'storage/logs/scheduler-service.log'
try {
    $taskLock = [IO.File]::Open($taskLockPath, [IO.FileMode]::OpenOrCreate, [IO.FileAccess]::ReadWrite, [IO.FileShare]::None)
} catch [IO.IOException] { exit 0 }
try {
    Set-Location -LiteralPath $taskProject
    while ($true) {
        try {
            if ((Test-Path -LiteralPath $taskLogPath) -and (Get-Item -LiteralPath $taskLogPath).Length -gt 5242880) {
                Move-Item -LiteralPath $taskLogPath -Destination ($taskLogPath + '.previous') -Force
            }
            & $Php artisan schedule:run --no-interaction 2>&1 | Out-File -LiteralPath $taskLogPath -Append -Encoding utf8
        } catch {
            "$(Get-Date -Format o) Scheduler: $($_.Exception.Message)" | Out-File -LiteralPath $taskLogPath -Append -Encoding utf8
        }
        $taskNow = Get-Date
        $taskNextMinute = $taskNow.AddMinutes(1).AddSeconds(-$taskNow.Second).AddMilliseconds(-$taskNow.Millisecond)
        Start-Sleep -Milliseconds ([Math]::Max(250, [int]($taskNextMinute - $taskNow).TotalMilliseconds))
    }
} finally { $taskLock.Dispose() }
