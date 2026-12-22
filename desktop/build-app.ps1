# Build Script for YBT Procurement Windows Installer (.exe)
$ErrorActionPreference = "Stop"

$desktopDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$rootDir = Split-Path -Parent $desktopDir
$sourceApp = Join-Path $rootDir "YBT-PROCUREMENT"
$sourcePhp = "C:\Users\HP\php"
$resApp = Join-Path $desktopDir "resources\app"
$resPhp = Join-Path $desktopDir "resources\php"

Write-Host "==> Staging application files..." -ForegroundColor Cyan
if (Test-Path $resApp) { Remove-Item $resApp -Recurse -Force }
if (Test-Path $resPhp) { Remove-Item $resPhp -Recurse -Force }
New-Item -ItemType Directory -Force -Path $resApp, $resPhp | Out-Null

# Copy PHP web app (excluding uploads cache if huge, keep structure)
Copy-Item -Path "$sourceApp\*" -Destination $resApp -Recurse -Force

# Copy PHP runtime so end-users don't need PHP installed
Write-Host "==> Staging PHP runtime..." -ForegroundColor Cyan
Copy-Item -Path "$sourcePhp\*" -Destination $resPhp -Recurse -Force

Push-Location $desktopDir
try {
    if (-not (Test-Path "node_modules")) {
        Write-Host "==> Installing Electron & electron-builder..." -ForegroundColor Cyan
        npm install
    }
    Write-Host "==> Building Windows NSIS installer (.exe)..." -ForegroundColor Cyan
    npm run dist
    Write-Host ""
    Write-Host "BUILD COMPLETE! Installer is inside:" -ForegroundColor Green
    Get-ChildItem -Path "dist" -Filter "*.exe" | ForEach-Object {
        Write-Host ("  -> {0} ({1:N1} MB)" -f $_.FullName, ($_.Length / 1MB)) -ForegroundColor Yellow
    }
} finally {
    Pop-Location
}
