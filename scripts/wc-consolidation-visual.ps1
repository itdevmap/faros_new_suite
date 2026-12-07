$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
$taskRoot = Split-Path $PSScriptRoot -Parent
$taskBrowser = Join-Path $taskRoot 'docs/evidence/wc-consolidation/2026-11-22/browser'
$taskVerification = Join-Path $taskRoot 'docs/ui-reference/verification'
New-Item -ItemType Directory -Path $taskVerification -Force | Out-Null
Copy-Item -LiteralPath (Join-Path $taskBrowser 'visual-final-desktop.png') -Destination (Join-Path $taskVerification 'faros_ringkasan_konsolidasi_actual.png')
$taskImage = [System.Drawing.Image]::FromFile((Join-Path $taskBrowser 'visual-final-reference.png'))
$taskCrop = New-Object System.Drawing.Bitmap 1672,941
$taskGraphics = [System.Drawing.Graphics]::FromImage($taskCrop)
try {
    # Reference excludes navigation/topbar. Retain the original full browser PNG;
    # crop workspace only for like-sized comparison, without changing any pixels/data.
    $taskGraphics.DrawImage($taskImage,(New-Object System.Drawing.Rectangle 0,0,1672,941),268,56,1672,941,[System.Drawing.GraphicsUnit]::Pixel)
    $taskCrop.Save((Join-Path $taskVerification 'faros_ringkasan_konsolidasi_content_aligned.png'),[System.Drawing.Imaging.ImageFormat]::Png)
} finally { $taskGraphics.Dispose(); $taskCrop.Dispose(); $taskImage.Dispose() }
Write-Output 'Saved original desktop and workspace-aligned 1672x941 evidence.'
