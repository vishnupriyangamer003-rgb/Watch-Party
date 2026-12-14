# Retry wrapper for a FAILED elevated-setup run (corrupt MySQL data dir).
# Stops MySQL84, removes the just-created (empty of app data) data directory,
# then re-runs scripts\elevated-setup.ps1 which re-initializes everything.
$ErrorActionPreference = 'Stop'
$mysqlBase = 'C:\Program Files\MySQL\MySQL Server 8.4'

Write-Output '[retry] stopping MySQL84...'
Stop-Service -Name 'MySQL84' -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 2

$dataDir = Join-Path $mysqlBase 'data'
if (Test-Path $dataDir) {
    Write-Output '[retry] removing corrupt data dir (contains NO app data - fresh init only)...'
    Remove-Item -Recurse -Force $dataDir
}

Write-Output '[retry] re-running elevated-setup.ps1...'
& 'C:\Users\DELL\Downloads\App\scripts\elevated-setup.ps1'
exit $LASTEXITCODE
