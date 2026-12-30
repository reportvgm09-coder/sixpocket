# Runs a development copy of The Six Pocket on a Windows PC, with nothing to
# install: PHP, Composer and Node are downloaded once from their own sites,
# checked, and kept in .dev-tools inside this folder. Pages refresh by
# themselves when a screen's files change. Data is demo data in
# database/database.sqlite. -Check starts everything, tests it and stops.
# -Demo runs the whole system instead: the website, and beside it the club PC's
# counter with its sync and its lights. It keeps its own data
# (database/demo-*.sqlite), so the development copy's stays as it is.
# -Share, with -Demo, also answers other devices on the same Wi-Fi, like an iPad.
# Plain ASCII on purpose: Windows PowerShell 5 misreads anything else.
param([switch]$Check, [switch]$Reset, [switch]$Demo, [switch]$Share)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$tools = Join-Path $root '.dev-tools'
$site = 'http://127.0.0.1:8000'
$pc = 'http://127.0.0.1:8001'
$hot = Join-Path $root 'public\hot'
New-Item -ItemType Directory -Force $tools | Out-Null

function Say($text) { Write-Host "`n$text" -ForegroundColor Magenta }
function Run($what, [scriptblock]$command) {
    & $command
    if ($LASTEXITCODE -ne 0) { throw "$what failed. The reason is above." }
}
function Get-Checked($url, $file, $sha256) {
    Invoke-WebRequest $url -OutFile $file -UseBasicParsing -UserAgent 'Mozilla/5.0'
    if ((Get-FileHash $file -Algorithm SHA256).Hash -ne $sha256) { Remove-Item $file; throw "The download from $url was damaged. Try again." }
}
function Get-Text($url) {
    $c = (Invoke-WebRequest $url -UseBasicParsing -UserAgent 'Mozilla/5.0').Content
    if ($c -is [byte[]]) { [Text.Encoding]::ASCII.GetString($c) } else { $c }
}
function Test-Port($port) {
    $client = New-Object Net.Sockets.TcpClient
    try { $client.Connect('127.0.0.1', $port); $true } catch { $false } finally { $client.Dispose() }
}

$running = @()
$listen = if ($Demo -and $Share) { '0.0.0.0' } else { '127.0.0.1' }
try {
    if ($Demo -and $Share) {
        # This PC's address on the network that has a router.
        $lan = Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway } | ForEach-Object { $_.IPv4Address.IPAddress } | Select-Object -First 1
        if (-not $lan) { throw 'This PC is not on a network. Join the Wi-Fi first.' }
    }
    if (Test-Port 8000) { throw 'Something already runs on port 8000. Is the dev copy open in another window? Close it first.' }
    if ($Demo -and (Test-Port 8001)) { throw 'Something already runs on port 8001. Close the other demo window first.' }

    # --- the tools, once
    $phpDir = Join-Path $tools 'php'
    if (-not (Test-Path "$phpDir\php.ini")) {
        Say 'Downloading PHP...'
        $release = (Get-Text 'https://windows.php.net/downloads/releases/releases.json' | ConvertFrom-Json).'8.3'
        $build = ($release.PSObject.Properties | Where-Object { $_.Name -like 'nts-*-x64' } | Select-Object -First 1).Value.zip
        Get-Checked "https://windows.php.net/downloads/releases/$($build.path)" "$tools\php.zip" $build.sha256
        Expand-Archive "$tools\php.zip" $phpDir -Force
        Remove-Item "$tools\php.zip"
        & "$phpDir\php.exe" -v | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'PHP needs the Microsoft Visual C++ Redistributable (x64). Install it from https://aka.ms/vs/17/release/vc_redist.x64.exe and try again.' }
        $extensions = 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip'
        @("extension_dir=`"$phpDir\ext`"", 'memory_limit=512M', 'upload_max_filesize=20M', 'post_max_size=25M') + ($extensions | ForEach-Object { "extension=$_" }) |
            Set-Content "$phpDir\php.ini" -Encoding ASCII
    }
    if (-not (Test-Path "$tools\composer.phar")) {
        Say 'Downloading Composer...'
        $sum = ((Get-Text 'https://getcomposer.org/download/latest-stable/composer.phar.sha256sum') -split '\s+')[0]
        Get-Checked 'https://getcomposer.org/download/latest-stable/composer.phar' "$tools\composer.phar" $sum
    }
    if (-not (Test-Path "$tools\node\node.exe")) {
        Say 'Downloading Node...'
        $line = (Get-Text 'https://nodejs.org/dist/latest-v22.x/SHASUMS256.txt') -split "`n" | Where-Object { $_ -match 'win-x64\.zip' } | Select-Object -First 1
        $sum, $name = $line.Trim() -split '\s+'
        Get-Checked "https://nodejs.org/dist/latest-v22.x/$name" "$tools\node.zip" $sum
        Expand-Archive "$tools\node.zip" $tools -Force
        Rename-Item (Join-Path $tools ($name -replace '\.zip$', '')) 'node'
        Remove-Item "$tools\node.zip"
    }
    $env:Path = "$phpDir;$tools\node;$env:Path"

    # --- the project's packages, again only when their lists change
    function Update-Packages($lock, $folder, [scriptblock]$install) {
        $mark = Join-Path $tools "$lock.installed"
        $now = (Get-FileHash $lock).Hash
        if ((Test-Path $folder) -and (Test-Path $mark) -and ((Get-Content $mark) -eq $now)) { return }
        Say "Installing packages from $lock (a few minutes the first time)..."
        Run 'Installing packages' $install
        Set-Content $mark $now
    }
    Update-Packages 'composer.lock' 'vendor' { php "$tools\composer.phar" install --no-interaction --no-progress --prefer-dist }
    Update-Packages 'package-lock.json' 'node_modules' { npm.cmd ci --no-fund --no-audit }

    # --- settings and demo data
    if (-not (Test-Path '.env')) {
        (Get-Content '.env.example') -replace '^APP_URL=.*', "APP_URL=$site" | Set-Content '.env' -Encoding ASCII
        Run 'Making the app key' { php artisan key:generate }
    }
    $db = if ($Demo) { 'database\demo-site.sqlite' } else { 'database\database.sqlite' }
    $pcDb = 'database\demo-club-pc.sqlite'
    if ($Demo) {
        $env:DB_CONNECTION = 'sqlite'
        $env:SIXPOCKET_MODE = 'cloud'
        $env:DB_DATABASE = Join-Path $root $db
    }
    if ($Reset) {
        # Both together: the club PC's data belongs to the website it was paired with.
        $stamp = Get-Date -Format yyyyMMdd-HHmmss
        if (Test-Path $db) { Move-Item $db "database\old-$stamp.sqlite" }
        if ($Demo -and (Test-Path $pcDb)) { Move-Item $pcDb "database\old-club-pc-$stamp.sqlite" }
    }
    $seeded = Join-Path $tools $(if ($Demo) { 'demo-site-data' } else { 'demo-data' })
    if (-not (Test-Path $db)) { New-Item $db | Out-Null; Remove-Item $seeded -ErrorAction SilentlyContinue }
    Run 'Setting up the database' { php artisan migrate --force }
    if (-not (Test-Path $seeded)) {
        Run 'Adding the demo data' { php artisan db:seed --class=DemoSeeder --force }
        New-Item $seeded | Out-Null
    }

    # --- run
    Remove-Item $hot -ErrorAction SilentlyContinue
    if ($Demo) {
        # Finished styles, not live ones: nothing reloads in front of the client.
        Say 'Building the screens...'
        Run 'Building the screens' { npm.cmd run build }
        $running += Start-Process 'php.exe' "artisan serve --host=$listen --port=8000 --no-reload" -PassThru -NoNewWindow
        $until = (Get-Date).AddSeconds(60)
        while (-not (Test-Port 8000)) {
            if ($running[0].HasExited -or (Get-Date) -gt $until) { throw 'The website did not start. The reason is above.' }
            Start-Sleep -Milliseconds 300
        }
        $fresh = -not (Test-Path $pcDb)
        $code = 'none'
        if ($fresh) {
            $out = (php artisan sixpocket:hub-pair six-pocket --force) -join "`n"
            if ($out -notmatch 'Pairing code: (\S+)') { throw "No pairing code: $out" }
            $code = $Matches[1]
            New-Item $pcDb | Out-Null
        }
        # From here on every program is the club PC. Its own cookie name, or
        # signing in on one of the two would sign the other out.
        $env:SIXPOCKET_MODE = 'hub'
        $env:DB_DATABASE = Join-Path $root $pcDb
        $env:SIXPOCKET_WEBSITE = $site
        $env:APP_URL = $pc
        $env:SESSION_COOKIE = 'sixpocket_club_pc'
        try {
            Run 'Setting up the club PC' { php artisan migrate --force }
            Run 'Pairing the club PC' { php artisan sixpocket:hub-join $site $code }
        }
        catch {
            if ($fresh) { Remove-Item $pcDb } # so the next start pairs again
            throw
        }
        $running += Start-Process 'php.exe' "artisan serve --host=$listen --port=8001 --no-reload" -PassThru -NoNewWindow
        $running += Start-Process 'php.exe' 'artisan sixpocket:sync --loop' -PassThru -NoNewWindow
        $running += Start-Process 'php.exe' 'artisan sixpocket:lights --loop' -PassThru -NoNewWindow
    }
    else {
        $running += Start-Process 'node.exe' 'node_modules\vite\bin\vite.js' -PassThru -NoNewWindow
        $running += Start-Process 'php.exe' 'artisan serve --host=127.0.0.1 --port=8000 --no-reload' -PassThru -NoNewWindow
    }
    $until = (Get-Date).AddSeconds(60)
    while (-not ((Test-Port 8000) -and $(if ($Demo) { Test-Port 8001 } else { Test-Path $hot }))) {
        if (($running | Where-Object { $_.HasExited }) -or (Get-Date) -gt $until) { throw 'The dev copy did not start. The reason is above.' }
        Start-Sleep -Milliseconds 300
    }

    if ($Check -and $Demo) {
        if ((Get-Text "$site/menu") -notmatch 'menu-cards') { throw 'The website does not answer.' }
        if ((Get-Text "$pc/login") -notmatch 'password') { throw 'The club PC does not show its sign-in page.' }
        if ($Share -and (Get-Text "http://${lan}:8001/login") -notmatch 'password') { throw 'The counter does not answer on the network.' }
        Start-Sleep -Seconds 6
        if ($running | Where-Object { $_.HasExited }) { throw 'A program stopped. The reason is above.' }
        Say 'Demo check passed.'
        return
    }
    if ($Check) {
        $page = Get-Text "$site/login"
        $style = "$((Get-Content $hot -Raw).Trim())/resources/css/counter.css"
        if ($page -notmatch 'resources/css/app\.css') { throw 'The login page does not use the live styles.' }
        if ((Get-Text $style).Length -lt 1000) { throw 'The live counter styles are not served.' }
        Say 'Check passed.'
        return
    }

    $open = if ($Demo) { "$pc/counter" } else { "$site/counter" }
    if ($Demo) { Say "Club PC counter: $open    Website: $site" } else { Say "The dev copy is running at $open" }
    Write-Host 'Staff: 91234 56789   Owner: 98765 43210   Password: sixpocket-demo'
    if ($Demo -and $Share) {
        Say "On the iPad, on the same Wi-Fi, open Safari and type:"
        Write-Host "  Counter:  http://${lan}:8001"
        Write-Host "  Website:  http://${lan}:8000"
        Write-Host 'If Windows asks about PHP and the network, press Allow. Anyone on this Wi-Fi can open these pages while this window is open.'
    }
    Write-Host 'Leave this window open. Press Ctrl+C here to stop.'
    if ($Demo) { Start-Process $site }
    Start-Process $open
    while (-not ($running | Where-Object { $_.HasExited })) { Start-Sleep -Seconds 1 }
    if ($Demo) { throw 'One of the programs stopped. The reason is above. Close this window and start again.' }
}
catch {
    Write-Host "`n$($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
finally {
    # artisan serve runs PHP as a child, so each is stopped with its children.
    foreach ($p in $running) { if ($p -and -not $p.HasExited) { taskkill /T /F /PID $p.Id 2>&1 | Out-Null } }
    Remove-Item $hot -ErrorAction SilentlyContinue
}
