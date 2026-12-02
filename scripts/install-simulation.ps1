param([string]$Php = '', [switch]$Remove)
$ErrorActionPreference = 'Stop'
$simProject = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$simRunner = Join-Path $PSScriptRoot 'run-simulation.ps1'
$simShortcutPath = Join-Path ([Environment]::GetFolderPath('Startup')) 'Gudang Andra Simulasi.lnk'
$simShell = New-Object -ComObject WScript.Shell
if (Test-Path -LiteralPath $simShortcutPath) {
    $simExisting = $simShell.CreateShortcut($simShortcutPath)
    if ($simExisting.Arguments -notlike "*$simRunner*") { throw 'Shortcut bukan milik proyek ini; tidak diubah.' }
}
if ($Remove) {
    if (Test-Path -LiteralPath $simShortcutPath) { Remove-Item -LiteralPath $simShortcutPath }
    Write-Output 'Autostart simulasi dihapus. Proses yang sedang berjalan berakhir saat keluar dari Windows.'
    exit
}
if (!$Php) { $Php = (Get-Command php -ErrorAction Stop).Source }
$simPowerShell = Join-Path $PSHOME 'powershell.exe'
$simArguments = '-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $simRunner + '" -Php "' + $Php + '"'
$simShortcut = $simShell.CreateShortcut($simShortcutPath)
$simShortcut.TargetPath = $simPowerShell
$simShortcut.Arguments = $simArguments
$simShortcut.WorkingDirectory = $simProject
$simShortcut.WindowStyle = 7
$simShortcut.Description = 'Gudang Andra SIMULASI Payakumbuh: situs localhost:8014 dan jadwal terpisah.'
$simShortcut.Save()
Start-Process -FilePath $simPowerShell -ArgumentList $simArguments -WorkingDirectory $simProject -WindowStyle Hidden | Out-Null
Write-Output 'Situs dan jadwal simulasi berjalan di http://127.0.0.1:8014; autostart terpasang.'
