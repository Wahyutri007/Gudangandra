param([int]$Port = 8000, [int]$VitePort = 5173)
$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'start-note-reader.ps1')
if ($LASTEXITCODE -and $LASTEXITCODE -ne 0) { throw 'Pembaca nota belum siap.' }
& (Join-Path $project 'dev.ps1') -Port $Port -VitePort $VitePort
