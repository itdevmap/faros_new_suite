$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
Write-Host 'FAROS local UI evaluation - synthetic demo, not Laravel/MySQL/SAP live' -ForegroundColor Cyan
if (Get-Command php -ErrorAction SilentlyContinue) {
  Write-Host 'Open http://127.0.0.1:8765 in a browser. Ctrl+C to stop.' -ForegroundColor Green
  php -S 127.0.0.1:8765 -t demo/public demo/public/index.php
} elseif (Get-Command node -ErrorAction SilentlyContinue) {
  Write-Host 'PHP not found; starting Node static fallback. Open http://127.0.0.1:8765. Ctrl+C to stop.' -ForegroundColor Yellow
  node scripts/demo-server.cjs
} else {
  throw 'Neither PHP nor Node found. Install PHP or Node.js; the demo itself does not need MySQL, Composer or SAP credentials.'
}
