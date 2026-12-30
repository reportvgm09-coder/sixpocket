# Runs a development copy of The Six Pocket on a Windows PC, with nothing to
# install: PHP, Composer and Node are downloaded once from their own sites,
# checked, and kept in .dev-tools inside this folder. Pages refresh by
# themselves when a screen's files change. Data is demo data in
# database/database.sqlite. -Check starts everything, tests it and stops.
# Plain ASCII on purpose: Windows PowerShell 5 misreads anything else.
param([switch]$Check, [switch]$Reset)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$tools = Join-Path $root '.dev-tools'
$site = 'http://127.0.0.1:8000'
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

$vite = $null
$php = $null
try {
    if (Test-Port 8000) { throw 'Something already runs on port 8000. Is the dev copy open in another window? Close it first.' }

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
    $db = 'database\database.sqlite'
    if ($Reset -and (Test-Path $db)) {
        Move-Item $db "database\old-$(Get-Date -Format yyyyMMdd-HHmmss).sqlite"
    }
    $seeded = Join-Path $tools 'demo-data'
    if (-not (Test-Path $db)) { New-Item $db | Out-Null; Remove-Item $seeded -ErrorAction SilentlyContinue }
    Run 'Setting up the database' { php artisan migrate --force }
    if (-not (Test-Path $seeded)) {
        Run 'Adding the demo data' { php artisan db:seed --class=DemoSeeder --force }
        New-Item $seeded | Out-Null
    }

    # --- run
    Remove-Item $hot -ErrorAction SilentlyContinue
    $vite = Start-Process 'node.exe' 'node_modules\vite\bin\vite.js' -PassThru -NoNewWindow
    $php = Start-Process 'php.exe' 'artisan serve --host=127.0.0.1 --port=8000 --no-reload' -PassThru -NoNewWindow
    $until = (Get-Date).AddSeconds(60)
    while (-not ((Test-Path $hot) -and (Test-Port 8000))) {
        if ($vite.HasExited -or $php.HasExited -or (Get-Date) -gt $until) { throw 'The dev copy did not start. The reason is above.' }
        Start-Sleep -Milliseconds 300
    }

    if ($Check) {
        $page = Get-Text "$site/login"
        $style = "$((Get-Content $hot -Raw).Trim())/resources/css/counter.css"
        if ($page -notmatch 'resources/css/app\.css') { throw 'The login page does not use the live styles.' }
        if ((Get-Text $style).Length -lt 1000) { throw 'The live counter styles are not served.' }
        Say 'Check passed.'
        return
    }

    Say "The dev copy is running at $site/counter"
    Write-Host 'Staff: 91234 56789   Owner: 98765 43210   Password: sixpocket-demo'
    Write-Host 'Leave this window open. Press Ctrl+C here to stop.'
    Start-Process "$site/counter"
    while (-not ($vite.HasExited -or $php.HasExited)) { Start-Sleep -Seconds 1 }
}
catch {
    Write-Host "`n$($_.Exception.Message)" -ForegroundColor Red
    exit 1
}
finally {
    # artisan serve runs PHP as a child, so each is stopped with its children.
    foreach ($p in $vite, $php) { if ($p -and -not $p.HasExited) { taskkill /T /F /PID $p.Id 2>&1 | Out-Null } }
    Remove-Item $hot -ErrorAction SilentlyContinue
}
