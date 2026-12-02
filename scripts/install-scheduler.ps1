param([string]$Php = '', [switch]$Remove)
$ErrorActionPreference = 'Stop'
$taskProject = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$taskRunner = Join-Path $PSScriptRoot 'run-scheduler.ps1'
$taskStartup = [Environment]::GetFolderPath('Startup')
$taskShortcutPath = Join-Path $taskStartup 'Gudang Andra Scheduler.lnk'
if ($Remove) {
    if (Test-Path -LiteralPath $taskShortcutPath) {
        $taskShell = New-Object -ComObject WScript.Shell
        $taskExisting = $taskShell.CreateShortcut($taskShortcutPath)
        if ($taskExisting.Arguments -notlike "*$taskRunner*") { throw 'Shortcut bukan milik proyek ini; tidak dihapus.' }
        Remove-Item -LiteralPath $taskShortcutPath
    }
    Write-Output 'Autostart scheduler dihapus. Proses yang sedang berjalan tetap aktif sampai Windows keluar.'
    exit
}
if (!$Php) { $Php = (Get-Command php -ErrorAction Stop).Source }
if (!(Test-Path -LiteralPath $Php)) { throw 'PHP tidak ditemukan.' }
$taskPowerShell = Join-Path $PSHOME 'powershell.exe'
$taskArguments = '-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $taskRunner + '" -Php "' + $Php + '"'
$taskShell = New-Object -ComObject WScript.Shell
if (Test-Path -LiteralPath $taskShortcutPath) {
    $taskExisting = $taskShell.CreateShortcut($taskShortcutPath)
    if ($taskExisting.Arguments -notlike "*$taskRunner*") { throw 'Shortcut scheduler sudah dipakai proyek lain; tidak ditimpa.' }
}
$taskShortcut = $taskShell.CreateShortcut($taskShortcutPath)
$taskShortcut.TargetPath = $taskPowerShell
$taskShortcut.Arguments = $taskArguments
$taskShortcut.WorkingDirectory = $taskProject
$taskShortcut.WindowStyle = 7
$taskShortcut.Description = 'Jadwal otomatis Gudang Andra: prediksi, sumber data, dan tutup buku.'
$taskShortcut.Save()
Start-Process -FilePath $taskPowerShell -ArgumentList $taskArguments -WorkingDirectory $taskProject -WindowStyle Hidden | Out-Null
Write-Output 'Scheduler berjalan tersembunyi dan otomatis mulai ketika pengguna ini masuk Windows.'
Write-Output $taskShortcutPath
