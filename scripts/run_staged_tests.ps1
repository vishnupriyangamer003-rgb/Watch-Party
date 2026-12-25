param(
    [string]$RenderBaseUrl = "https://watch-party-tm22.onrender.com"
)

$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $PSScriptRoot
$BackendDir = Join-Path $RepoRoot "backend"
$FrontendDir = Join-Path $RepoRoot "frontend"
$LiveEnvPath = Join-Path $BackendDir "live.env"
$CaBundle = "E:\xampp\apache\bin\curl-ca-bundle.crt"

$script:Results = @()

function Invoke-Stage {
    param(
        [int]$Number,
        [int]$Total,
        [string]$Title,
        [scriptblock]$Action
    )

    Write-Host ""
    Write-Host ("=" * 68) -ForegroundColor DarkGray
    Write-Host "[STAGE $Number/$Total] $Title ... RUNNING" -ForegroundColor Cyan
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $status = "PASS"
    $detail = ""

    try {
        $out = & $Action
        if ($out -is [hashtable] -and $out.ContainsKey("Status")) {
            $status = $out.Status
            $detail = [string]$out.Detail
        } elseif ($out) {
            $detail = ($out | Out-String).Trim()
        }
    } catch {
        $status = "FAIL"
        $detail = $_.Exception.Message
    }

    $sw.Stop()
    $sec = [Math]::Round($sw.Elapsed.TotalSeconds, 2)

    $color = switch ($status) {
        "PASS" { "Green" }
        "SKIP" { "Yellow" }
        default { "Red" }
    }
    Write-Host "[STAGE $Number/$Total] $Title -> $status (${sec}s)" -ForegroundColor $color
    if ($detail) {
        Write-Host "  Detail: $detail" -ForegroundColor Gray
    }

    $script:Results += [PSCustomObject]@{
        Stage   = "$Number/$Total"
        Name    = $Title
        Status  = $status
        Seconds = $sec
        Detail  = $detail
    }
}

function Get-EnvMap([string]$Path) {
    $map = @{}
    if (-not (Test-Path $Path)) { return $map }
    foreach ($raw in Get-Content $Path) {
        $line = $raw.Trim()
        if ($line -and -not $line.StartsWith("#") -and $line.Contains("=")) {
            $k, $v = $line -split "=", 2
            $map[$k.Trim()] = $v.Trim().Trim('"').Trim("'")
        }
    }
    return $map
}

# Stage 1: Backend PHP Syntax Lint
Invoke-Stage -Number 1 -Total 6 -Title "Backend PHP Syntax Lint" -Action {
    $dirs = @("app", "config", "routes", "database\migrations", "tests")
    $files = @()
    foreach ($d in $dirs) {
        $full = Join-Path $BackendDir $d
        if (Test-Path $full) {
            $files += Get-ChildItem -Path $full -Recurse -Filter *.php
        }
    }
    $failed = @()
    foreach ($f in $files) {
        $res = & php -l $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) {
            $failed += "$($f.Name): $res"
        }
    }
    if ($failed.Count -gt 0) {
        throw ($failed -join "; ")
    }
    return @{ Status = "PASS"; Detail = "$($files.Count) PHP files linted with 0 syntax errors." }
}

# Stage 2: Supabase PostgreSQL Connection & Schema
Invoke-Stage -Number 2 -Total 6 -Title "Supabase PostgreSQL Connection & Schema" -Action {
    if (-not (Test-Path $LiveEnvPath)) {
        return @{ Status = "SKIP"; Detail = "backend/live.env not found." }
    }
    $envMap = Get-EnvMap $LiveEnvPath
    if ($envMap["DB_CONNECTION"] -ne "pgsql") {
        return @{ Status = "SKIP"; Detail = "DB_CONNECTION in live.env is not pgsql." }
    }

    $php = @'
<?php
$env = [];
foreach (file($argv[1], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === "" || str_starts_with($line, "#") || !str_contains($line, "=")) continue;
    [$k, $v] = explode("=", $line, 2);
    $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
}
$dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s;sslmode=%s", $env["DB_HOST"], $env["DB_PORT"], $env["DB_DATABASE"], $env["DB_SSLMODE"] ?? "require");
$pdo = new PDO($dsn, $env["DB_USERNAME"], $env["DB_PASSWORD"], [PDO::ATTR_TIMEOUT => 10, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ver = $pdo->query("SELECT split_part(version(), ' ', 2)")->fetchColumn();
$tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
$required = ["users", "watch_rooms", "videos", "storage_files", "system_settings"];
$missing = array_diff($required, $tables);
if (count($missing) > 0) {
    fwrite(STDERR, "Missing tables: " . implode(", ", $missing));
    exit(2);
}
echo "PostgreSQL $ver connected; " . count($tables) . " public tables verified.";
'@
    $tmp = Join-Path $env:TEMP "wp_stage2_db.php"
    Set-Content -Path $tmp -Value $php -Encoding UTF8
    try {
        $out = & php -d extension=pdo_pgsql -d extension=pgsql $tmp $LiveEnvPath 2>&1
        if ($LASTEXITCODE -ne 0) {
            throw ($out | Out-String).Trim()
        }
        return @{ Status = "PASS"; Detail = ($out | Out-String).Trim() }
    } finally {
        Remove-Item $tmp -Force -ErrorAction SilentlyContinue
    }
}

# Stage 3: Backblaze B2 Private Storage, Range 206 & Cleanup
Invoke-Stage -Number 3 -Total 6 -Title "Backblaze B2 Storage & Range 206" -Action {
    if (-not (Test-Path $LiveEnvPath)) {
        return @{ Status = "SKIP"; Detail = "backend/live.env not found." }
    }
    $envMap = Get-EnvMap $LiveEnvPath
    if (-not $envMap["B2_KEY_ID"] -or -not $envMap["B2_APPLICATION_KEY"]) {
        return @{ Status = "SKIP"; Detail = "B2 credentials not set in live.env." }
    }

    $php = @'
<?php
require $argv[1] . "/vendor/autoload.php";
foreach (file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === "" || str_starts_with($line, "#") || !str_contains($line, "=")) continue;
    [$k, $v] = explode("=", $line, 2);
    $val = trim($v, " \t\n\r\0\x0B\"'");
    putenv(trim($k) . "=" . $val);
    $_ENV[trim($k)] = $val;
    $_SERVER[trim($k)] = $val;
}
$app = require $argv[1] . "/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$provider = app(\App\Services\Storage\StorageFactory::class)->provider("b2");
if (!$provider->testConnection()) {
    fwrite(STDERR, "B2 testConnection() failed.");
    exit(2);
}
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "wp_stage3_" . uniqid() . ".mp4";
$payload = str_repeat("STAGE3_B2_TEST_", 20);
file_put_contents($tmp, $payload);
$key = "WatchParty/tests/stage3-" . uniqid() . ".mp4";
$provider->uploadProcessedFile($tmp, $key, "video/mp4");
@unlink($tmp);

$verified = $provider->verifyFile($key, strlen($payload));
$signedUrl = $provider->createPresignedDownloadUrl($key, 300);
$http = new \GuzzleHttp\Client(["http_errors" => false, "timeout" => 15]);
$rangeResp = $http->get($signedUrl, ["headers" => ["Range" => "bytes=0-15"]]);
$deleted = $provider->deleteFile($key);

if (!$verified || $rangeResp->getStatusCode() !== 206 || !$deleted) {
    fwrite(STDERR, "verified=$verified range_status=" . $rangeResp->getStatusCode() . " deleted=$deleted");
    exit(3);
}
echo "B2 connected, uploaded, verified, Range 206 OK (16 bytes), and deleted.";
'@
    $tmp = Join-Path $env:TEMP "wp_stage3_b2.php"
    Set-Content -Path $tmp -Value $php -Encoding UTF8
    $phpArgs = @("-d", "extension=pdo_pgsql", "-d", "extension=pgsql")
    if (Test-Path $CaBundle) {
        $phpArgs += @("-d", "curl.cainfo=$CaBundle", "-d", "openssl.cafile=$CaBundle")
    }
    $phpArgs += @($tmp, $BackendDir, $LiveEnvPath)
    try {
        $out = & php @phpArgs 2>&1
        if ($LASTEXITCODE -ne 0) {
            throw ($out | Out-String).Trim()
        }
        return @{ Status = "PASS"; Detail = ($out | Out-String).Trim() }
    } finally {
        Remove-Item $tmp -Force -ErrorAction SilentlyContinue
    }
}

# Stage 4: Live Render API & Super Admin Endpoint
Invoke-Stage -Number 4 -Total 6 -Title "Live Render API & Super Admin Check" -Action {
    $rootCode = (& curl.exe -sS -o NUL -w "%{http_code}" "$RenderBaseUrl/").Trim()
    $loginCode = (& curl.exe -sS -o NUL -w "%{http_code}" "$RenderBaseUrl/super-admin/login").Trim()
    $healthBody = (& curl.exe -sS "$RenderBaseUrl/health") | Out-String
    if ($rootCode -ne "200" -or $loginCode -ne "200") {
        throw "Unexpected status codes: / -> $rootCode, /super-admin/login -> $loginCode"
    }
    $dbOk = $healthBody -match '"database"\s*:\s*"ok"'
    if (-not $dbOk) {
        throw "Render /health did not report database=ok: $($healthBody.Trim())"
    }
    return @{ Status = "PASS"; Detail = "/ -> 200, /super-admin/login -> 200, /health database=ok" }
}

# Stage 5: Flutter Static Analysis
Invoke-Stage -Number 5 -Total 6 -Title "Flutter Static Analysis" -Action {
    $jdk = (Get-ChildItem "C:\Program Files\Eclipse Adoptium" -Directory -ErrorAction SilentlyContinue | Select-Object -First 1).FullName
    if ($jdk) { $env:JAVA_HOME = $jdk }
    $env:PATH = "C:\src\flutter\bin;$env:PATH"
    Push-Location $FrontendDir
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    try {
        $out = & flutter analyze --no-fatal-infos 2>&1
        if ($LASTEXITCODE -ne 0) {
            throw ($out | Out-String).Trim()
        }
        return @{ Status = "PASS"; Detail = "0 analyzer errors." }
    } finally {
        $ErrorActionPreference = $prevPref
        Pop-Location
    }
}

# Stage 6: Flutter Unit & Widget Tests
Invoke-Stage -Number 6 -Total 6 -Title "Flutter Unit & Widget Tests" -Action {
    $env:PATH = "C:\src\flutter\bin;$env:PATH"
    Push-Location $FrontendDir
    $prevPref = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    try {
        $out = & flutter test 2>&1
        $text = ($out | Out-String).Trim()
        if ($LASTEXITCODE -ne 0) {
            throw $text
        }
        $lastLine = ($text -split "`n" | Select-Object -Last 1).Trim()
        return @{ Status = "PASS"; Detail = $lastLine }
    } finally {
        $ErrorActionPreference = $prevPref
        Pop-Location
    }
}

Write-Host ""
Write-Host ("=" * 68) -ForegroundColor Cyan
Write-Host "STAGED TEST SUMMARY" -ForegroundColor Cyan
Write-Host ("=" * 68) -ForegroundColor Cyan
$script:Results | Format-Table -AutoSize Stage, Name, Status, Seconds, Detail

$failedCount = @($script:Results | Where-Object { $_.Status -eq "FAIL" }).Count
if ($failedCount -gt 0) {
    Write-Host "FAILED: $failedCount stage(s) failed." -ForegroundColor Red
    exit 1
}

Write-Host "ALL STAGES COMPLETED SUCCESSFULLY." -ForegroundColor Green
exit 0
