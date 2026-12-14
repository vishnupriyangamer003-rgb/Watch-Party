# Elevated setup for Watch Party (run as Administrator via UAC approval)
# - Initializes MySQL 8.4 (data dir, my.ini, service, accounts, database)
# - Installs + starts Memurai (Redis-compatible) on 6379
# - Creates .env from .env.example with the generated app DB password
# - Writes a result summary to %TEMP%\wp-setup-result.txt (outside the repo)
# All output is recorded in scripts\elevated-setup.log
$ErrorActionPreference = 'Stop'

$root    = Split-Path -Parent $PSScriptRoot            # App\ folder
$logPath = Join-Path $PSScriptRoot 'elevated-setup.log'
Start-Transcript -Path $logPath -Force | Out-Null

function New-RandomPassword {
    $chars = (48..57) + (65..90) + (97..122)          # 0-9 A-Z a-z
    -join (1..24 | ForEach-Object { [char](Get-Random -InputObject $chars) })
}

try {
    Write-Output "=== Watch Party elevated setup started: $(Get-Date -Format o) ==="

    # ---------- 1. MySQL ----------
    $mysqlBase = 'C:\Program Files\MySQL\MySQL Server 8.4'
    $mysqld    = Join-Path $mysqlBase 'bin\mysqld.exe'
    $mysqlCli  = Join-Path $mysqlBase 'bin\mysql.exe'

    if (-not (Test-Path $mysqld)) { throw "mysqld.exe not found at $mysqld" }
    Write-Output "[MySQL] server binary found"

    # 1a. my.ini (bind to localhost only, utf8mb4, strict mode)
    $myIniPath = Join-Path $mysqlBase 'my.ini'
    if (-not (Test-Path $myIniPath)) {
        $myIni = @"
[mysqld]
basedir=$($mysqlBase -replace '\\','/')
datadir=$($mysqlBase -replace '\\','/')/data
bind-address=127.0.0.1
port=3306
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
default-storage-engine=INNODB
sql-mode=STRICT_TRANS_TABLES
max_connections=100

[client]
port=3306
default-character-set=utf8mb4
"@
        Set-Content -Path $myIniPath -Value $myIni -Encoding ASCII
        Write-Output "[MySQL] my.ini created (bind 127.0.0.1, utf8mb4, STRICT mode)"
    } else { Write-Output "[MySQL] my.ini already present" }

    # 1b. initialize data directory (insecure root, password set below)
    $dataDir = Join-Path $mysqlBase 'data'
    if (-not (Test-Path (Join-Path $dataDir 'auto.cnf'))) {
        Write-Output '[MySQL] initializing data directory...'
        & $mysqld --initialize-insecure --basedir="$mysqlBase" --datadir="$dataDir"
        if ($LASTEXITCODE -ne 0) { throw "mysqld --initialize failed: $LASTEXITCODE" }
        Write-Output '[MySQL] data directory initialized'
    } else { Write-Output '[MySQL] data directory already initialized' }

    # 1c. service registration + start
    if (-not (Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue)) {
        & $mysqld --install MySQL84
        if ($LASTEXITCODE -ne 0) { throw "mysqld --install failed: $LASTEXITCODE" }
        Write-Output '[MySQL] service MySQL84 registered'
    }
    Start-Service -Name 'MySQL84'
    # wait until it accepts connections
    for ($i = 0; $i -lt 30; $i++) {
        $svc = Get-Service -Name 'MySQL84'
        if ($svc.Status -eq 'Running') { break }
        Start-Sleep -Seconds 1
    }
    Write-Output ("[MySQL] service status: " + (Get-Service MySQL84).Status)

    # service "Running" != ready to accept SQL — wait for the actual TCP port
    $mysqlReady = $false
    for ($i = 0; $i -lt 30; $i++) {
        if (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue) { $mysqlReady = $true; break }
        Start-Sleep -Seconds 1
    }
    if (-not $mysqlReady) { throw 'MySQL not listening on 127.0.0.1:3306' }
    Write-Output '[MySQL] listening on 127.0.0.1:3306'

    # 1d. accounts: strong root + app user, watchparty database
    $rootPass = New-RandomPassword
    $wpPass   = New-RandomPassword
    $sql = @"
ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootPass';
CREATE DATABASE IF NOT EXISTS watchparty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'wp_app'@'localhost' IDENTIFIED BY '$wpPass';
CREATE USER IF NOT EXISTS 'wp_app'@'127.0.0.1' IDENTIFIED BY '$wpPass';
GRANT ALL PRIVILEGES ON *.* TO 'wp_app'@'localhost';
GRANT ALL PRIVILEGES ON *.* TO 'wp_app'@'127.0.0.1';
FLUSH PRIVILEGES;
"@
    # root@localhost has an empty password after --initialize-insecure
    & $mysqlCli -u root --skip-password --execute=$sql
    if ($LASTEXITCODE -ne 0) { throw "MySQL account setup failed: $LASTEXITCODE" }
    Write-Output '[MySQL] root password set, watchparty DB + wp_app accounts created'

    # 1e. verify login with app credentials — capture FULL output for diagnosis
    #     (do NOT throw here: .env is written below first, so credentials are never lost)
    #     Use MYSQL_PWD + Continue so mysql's CLI password warning on stderr never terminates PowerShell.
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $env:MYSQL_PWD = $wpPass
    try {
        $verifyOut = & $mysqlCli -u wp_app -h 127.0.0.1 -e 'SELECT VERSION();' 2>&1 | Out-String
        $verifyCode = $LASTEXITCODE
    } finally {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
        $ErrorActionPreference = $prevEap
    }
    $verifyOk = ($verifyCode -eq 0)
    Write-Output ("[MySQL] verify exit=$verifyCode output=" + $verifyOut.Trim())
    if ($verifyOk) { Write-Output '[MySQL] wp_app login verified' }
    else           { Write-Output '[MySQL] wp_app login verification FAILED (continuing so credentials get saved)' }

    # ---------- 2. Memurai (Redis-compatible) ----------
    $memuraiSvc = Get-Service | Where-Object { $_.DisplayName -like '*Memurai*' } | Select-Object -First 1
    if (-not $memuraiSvc) {
        Write-Output '[Memurai] installing via winget...'
        $winget = Join-Path $env:LOCALAPPDATA 'Microsoft\WindowsApps\winget.exe'
        & $winget install --id Memurai.MemuraiDeveloper --silent --accept-package-agreements --accept-source-agreements --disable-interactivity
        if ($LASTEXITCODE -ne 0) { throw "winget Memurai install failed: $LASTEXITCODE" }
        $memuraiSvc = Get-Service | Where-Object { $_.DisplayName -like '*Memurai*' } | Select-Object -First 1
        if (-not $memuraiSvc) { throw 'Memurai service not found after install' }
    }
    Start-Service -Name $memuraiSvc.Name
    Start-Sleep -Seconds 3
    Write-Output ("[Memurai] service '" + $memuraiSvc.Name + "' status: " + (Get-Service $memuraiSvc.Name).Status)

    # wait for port 6379
    $portUp = $false
    for ($i = 0; $i -lt 20; $i++) {
        if (Get-NetTCPConnection -LocalPort 6379 -State Listen -ErrorAction SilentlyContinue) { $portUp = $true; break }
        Start-Sleep -Seconds 1
    }
    if (-not $portUp) { throw 'Memurai is not listening on 6379' }
    Write-Output '[Memurai] listening on 127.0.0.1:6379'

    # ---------- 3. backend/.env from backend/.env.example with real DB password ----------
    $envExample = Join-Path $root 'backend\.env.example'
    $envPath    = Join-Path $root 'backend\.env'
    if (-not (Test-Path $envPath)) {
        $envContent = Get-Content $envExample -Raw
        $envContent = $envContent -replace '(?m)^#?\s*DB_CONNECTION=.*$', 'DB_CONNECTION=mysql'
        $envContent = $envContent -replace '(?m)^#?\s*DB_HOST=.*$',       'DB_HOST=127.0.0.1'
        $envContent = $envContent -replace '(?m)^#?\s*DB_PORT=.*$',       'DB_PORT=3306'
        $envContent = $envContent -replace '(?m)^#?\s*DB_DATABASE=.*$',   'DB_DATABASE=watchparty'
        $envContent = $envContent -replace '(?m)^#?\s*DB_USERNAME=.*$',   'DB_USERNAME=wp_app'
        $envContent = $envContent -replace '(?m)^#?\s*DB_PASSWORD=.*$',   "DB_PASSWORD=$wpPass"
        Set-Content -Path $envPath -Value $envContent -Encoding UTF8
        Write-Output '[env] backend/.env created from backend/.env.example (DB credentials filled)'
    } else { Write-Output '[env] backend/.env already exists - left untouched' }

    # ---------- 4. result summary (outside the repo) ----------
    $result = @"
WATCH PARTY SETUP RESULT  $(Get-Date -Format o)
MySQL service:     MySQL84 RUNNING (127.0.0.1:3306)
MySQL root pass:   $rootPass      (local admin only - store safely, not in git)
App DB user/pass:  wp_app / $wpPass   (written to .env)
Database:          watchparty
wp_app verify:     $(if ($verifyOk) { 'OK' } else { "FAILED (exit=$verifyCode)" })
Memurai service:   RUNNING (127.0.0.1:6379)
"@
    $resultPath = Join-Path $env:TEMP 'wp-setup-result.txt'
    Set-Content -Path $resultPath -Value $result -Encoding UTF8
    Write-Output "=== RESULT FILE: $resultPath ==="

    # credentials are safely on disk now — only THEN fail on a bad verification
    if (-not $verifyOk) { throw "wp_app login verification failed (exit=$verifyCode) - see log for mysql output; credentials are in .env and the result file" }

    Write-Output '=== ELEVATED SETUP: SUCCESS ==='
}
catch {
    Write-Output ("=== ELEVATED SETUP FAILED: " + $_.Exception.Message + ' ===')
    # keep credentials recoverable on failure (file lives OUTSIDE the repo)
    $failLines = @("FAILED: " + $_.Exception.Message, "Time: $(Get-Date -Format o)")
    if ($rootPass) { $failLines += "MySQL root pass: $rootPass" }
    if ($wpPass)   { $failLines += "wp_app pass:     $wpPass" }
    $failPath = Join-Path $env:TEMP 'wp-setup-failed.txt'
    Set-Content -Path $failPath -Value $failLines -Encoding UTF8
    Write-Output "=== FAILURE FILE: $failPath ==="
    Stop-Transcript | Out-Null
    exit 1
}
Stop-Transcript | Out-Null
exit 0
