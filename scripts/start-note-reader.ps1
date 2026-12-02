param(
    [string]$RuntimeDirectory = (Join-Path $env:LOCALAPPDATA 'GudangAndraAI'),
    [string]$ModelDirectory = 'D:\GudangAndraModels',
    [int]$Port = 11435,
    [switch]$CpuOnly
)
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$server = Join-Path $RuntimeDirectory 'llama-server.exe'
if (!(Test-Path -LiteralPath $server)) {
    $server = Get-ChildItem -LiteralPath $RuntimeDirectory -Filter llama-server.exe -Recurse | Select-Object -First 1 -ExpandProperty FullName
}
$model = Join-Path $ModelDirectory 'Qwen3VL-2B-Instruct-Q4_K_M.gguf'
$projector = Join-Path $ModelDirectory 'mmproj-Qwen3VL-2B-Instruct-F16.gguf'
foreach ($required in @($server,$model,$projector)) {
    if (!$required -or !(Test-Path -LiteralPath $required)) { throw 'Jalankan scripts/setup-note-reader.ps1 terlebih dahulu.' }
}
try {
    $existing = Invoke-RestMethod "http://127.0.0.1:$Port/v1/models" -TimeoutSec 2
    if ($existing.data.id -contains 'gudangandra-nota') { Write-Host 'Pembaca nota sudah menyala.'; exit 0 }
} catch {}
if (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) { throw "Port $Port sudah dipakai layanan lain." }
$gpuLayers = if ($CpuOnly) { '0' } else { '99' }
$arguments = @('-m',('"'+$model+'"'),'--mmproj',('"'+$projector+'"'),'--alias','gudangandra-nota','--host','127.0.0.1','--port',"$Port",'-c','8192','-np','1','-t','4','-ngl',$gpuLayers,'--no-mmproj-offload','--no-webui')
$process = Start-Process -FilePath $server -ArgumentList $arguments -WorkingDirectory (Split-Path -Parent $server) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $project 'storage/logs/note-reader.log') -RedirectStandardError (Join-Path $project 'storage/logs/note-reader-error.log')
Set-Content -LiteralPath (Join-Path $project 'storage/framework/note-reader.pid') -Value $process.Id
Write-Host "Pembaca nota berjalan lokal di port $Port (PID $($process.Id)). Tunggu model selesai dimuat."
