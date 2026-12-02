$ErrorActionPreference = 'Stop'
$pidFile = Join-Path (Split-Path -Parent $PSScriptRoot) 'storage/framework/note-reader.pid'
if (!(Test-Path -LiteralPath $pidFile)) { Write-Host 'Pembaca nota belum berjalan dari proyek ini.'; exit 0 }
$readerId = [int](Get-Content -LiteralPath $pidFile)
$process = Get-CimInstance Win32_Process -Filter "ProcessId=$readerId"
if ($process -and $process.Name -eq 'llama-server.exe' -and $process.CommandLine -match '--alias gudangandra-nota') {
    Stop-Process -Id $readerId
}
Remove-Item -LiteralPath $pidFile
Write-Host 'Pembaca nota dihentikan.'
