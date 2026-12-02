param(
    [string]$RuntimeDirectory = (Join-Path $env:LOCALAPPDATA 'GudangAndraAI'),
    [string]$ModelDirectory = 'D:\GudangAndraModels'
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
New-Item -ItemType Directory -Path $RuntimeDirectory,$ModelDirectory -Force | Out-Null
function Get-VerifiedFile([string]$Url, [string]$Destination, [string]$Hash) {
    if ((Test-Path -LiteralPath $Destination) -and (Get-FileHash -LiteralPath $Destination -Algorithm SHA256).Hash -eq $Hash) { return }
    Write-Host "Mengunduh $([IO.Path]::GetFileName($Destination))"
    & curl.exe --location --fail --retry 3 --continue-at - --output $Destination $Url
    if ($LASTEXITCODE -ne 0) { throw "Unduhan gagal: $Destination" }
    if ((Get-FileHash -LiteralPath $Destination -Algorithm SHA256).Hash -ne $Hash) { throw "SHA256 tidak sesuai: $Destination" }
}
$packages = @(
    @{Name='llama-b12823-bin-win-cuda-12.4-x64.zip';Hash='5e850de49760bf246dd6a080a3a8a6cbc5d230ba0fda315a97a0570312b6f1d8'},
    @{Name='cudart-llama-bin-win-cuda-12.4-x64.zip';Hash='8c79a9b226de4b3cacfd1f83d24f962d0773be79f1e7b75c6af4ded7e32ae1d6'}
)
foreach ($package in $packages) {
    $marker = Join-Path $RuntimeDirectory ($package.Name+'.verified')
    if (Test-Path -LiteralPath $marker) { continue }
    $archive = Join-Path $RuntimeDirectory $package.Name
    Get-VerifiedFile "https://github.com/ggml-org/llama.cpp/releases/download/b12823/$($package.Name)" $archive $package.Hash
    Expand-Archive -LiteralPath $archive -DestinationPath $RuntimeDirectory -Force
    Set-Content -LiteralPath $marker -Value $package.Hash
    Remove-Item -LiteralPath $archive
}
$modelRepo = 'https://huggingface.co/Qwen/Qwen3-VL-2B-Instruct-GGUF/resolve/main'
Get-VerifiedFile "$modelRepo/Qwen3VL-2B-Instruct-Q4_K_M.gguf" (Join-Path $ModelDirectory 'Qwen3VL-2B-Instruct-Q4_K_M.gguf') '089d75c52f4b7ffc56ba998ffc50aae89fcafc755f9e7208aacca281dca6c2ae'
Get-VerifiedFile "$modelRepo/mmproj-Qwen3VL-2B-Instruct-F16.gguf" (Join-Path $ModelDirectory 'mmproj-Qwen3VL-2B-Instruct-F16.gguf') 'c3d5afbef5287953acd57b4043d2269456e5761a4eaccb3b71b062996970aea5'
Write-Host 'Model dan runtime siap. Jalankan scripts/start-note-reader.ps1.'
