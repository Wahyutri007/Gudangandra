param([int]$Port = 8000, [int]$VitePort = 5173, [string]$Php = '', [switch]$NoVite, [switch]$NoScheduler)
$ErrorActionPreference='Stop'
$project=$PSScriptRoot
if(!$Php){
    $laragonPhp='D:\laragon\bin\php\php-8.4.7-Win32-vs17-x64\php.exe'
    if(Test-Path -LiteralPath $laragonPhp){$Php=$laragonPhp}else{$Php=(Get-Command php -ErrorAction Stop).Source}
}
if([int](& $Php -r 'echo PHP_VERSION_ID;') -lt 80401){throw 'Gunakan PHP 8.4.1 atau lebih baru. PHP 8.4.7 tersedia di Laragon.'}
$extensions=& $Php -m
$flags=@()
if($extensions -notcontains 'zip'){$flags+=@('-d','extension=zip')}
if(!(Test-Path -LiteralPath (Join-Path $project 'vendor/autoload.php'))){throw 'Jalankan composer install terlebih dahulu.'}
$hotFile=Join-Path $project 'public/hot'
$viteUrl="http://127.0.0.1:$VitePort"
$viteProcess=$null
$ownsHotFile=$false
$scheduler=$null
if($NoVite -and !(Test-Path -LiteralPath (Join-Path $project 'public/build/manifest.json'))){throw 'Jalankan npm run build sebelum menggunakan -NoVite.'}
if(!$NoVite -and !(Test-Path -LiteralPath (Join-Path $project 'node_modules/vite/bin/vite.js'))){throw 'Jalankan npm ci terlebih dahulu.'}
try{
    if(!$NoVite){
        $reuseVite=$false
        if(Test-Path -LiteralPath $hotFile){
            $hotUrl=([IO.File]::ReadAllText($hotFile)).Trim()
            try{$reuseVite=($hotUrl -eq $viteUrl -and (Invoke-WebRequest "$viteUrl/@vite/client" -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200)}catch{}
            if(!$reuseVite -and $hotUrl -ne $viteUrl){throw "Vite proyek ini memakai $hotUrl. Sesuaikan -VitePort atau hentikan sesi Vite tersebut."}
        }
        if(!$reuseVite){
            if(Get-NetTCPConnection -LocalPort $VitePort -State Listen -ErrorAction SilentlyContinue){throw "Port Vite $VitePort sudah dipakai tetapi public/hot belum sesuai. Tunggu sesi Vite siap atau pilih -VitePort lain."}
            $node=(Get-Command node -ErrorAction Stop).Source
            $viteEntry=Join-Path $project 'node_modules/vite/bin/vite.js'
            $viteProcess=Start-Process -FilePath $node -ArgumentList @(('"'+$viteEntry+'"'),'--host','127.0.0.1','--port',"$VitePort",'--strictPort') -WorkingDirectory $project -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $project 'storage/logs/vite-local.log') -RedirectStandardError (Join-Path $project 'storage/logs/vite-local-error.log')
            $ready=$false
            for($attempt=0;$attempt -lt 50;$attempt++){
                if($viteProcess.HasExited){throw 'Vite gagal berjalan. Periksa storage/logs/vite-local-error.log dan port Vite.'}
                if(Test-Path -LiteralPath $hotFile){
                    try{$ready=(([IO.File]::ReadAllText($hotFile)).Trim() -eq $viteUrl -and (Invoke-WebRequest "$viteUrl/@vite/client" -UseBasicParsing -TimeoutSec 1).StatusCode -eq 200)}catch{}
                }
                if($ready){
                    $ownsHotFile=[bool](Get-NetTCPConnection -LocalPort $VitePort -State Listen -ErrorAction SilentlyContinue | Where-Object {$_.OwningProcess -eq $viteProcess.Id})
                    if($ownsHotFile){break}
                    $ready=$false
                }
                Start-Sleep -Milliseconds 200
            }
            if(!$ready){throw 'Vite belum siap. Periksa storage/logs/vite-local-error.log.'}
        }
        Write-Host "Vite HMR: $viteUrl (CSS, JavaScript, Blade dan komponen Livewire)"
    } elseif(Test-Path -LiteralPath $hotFile){
        throw 'Hentikan sesi Vite dan hapus public/hot yang sudah tidak aktif sebelum memakai -NoVite.'
    }
    if(!$NoScheduler){
        $scheduler=Start-Process -FilePath $Php -ArgumentList (@($flags)+@('artisan','schedule:work')) -WorkingDirectory $project -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $project 'storage/logs/scheduler-local.log') -RedirectStandardError (Join-Path $project 'storage/logs/scheduler-local-error.log')
    }
    Write-Host "Gudang Andra: http://127.0.0.1:$Port"
    Push-Location (Join-Path $project 'public')
    try{
        & $Php @flags -S "127.0.0.1:$Port" -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
    } finally {Pop-Location}
} finally {
    if($scheduler -and !$scheduler.HasExited){Stop-Process -Id $scheduler.Id}
    if($viteProcess){
        if(!$viteProcess.HasExited){Stop-Process -Id $viteProcess.Id}
        if($ownsHotFile -and (Test-Path -LiteralPath $hotFile) -and ([IO.File]::ReadAllText($hotFile)).Trim() -eq $viteUrl){Remove-Item -LiteralPath $hotFile}
    }
}
