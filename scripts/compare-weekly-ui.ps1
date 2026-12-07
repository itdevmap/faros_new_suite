Add-Type -AssemblyName System.Drawing
$refRoot = Join-Path (Get-Location) 'docs/ui-reference'
$outRoot = Join-Path $refRoot 'verification'
$mapping = @{
 'saldo-cutoff'='faros_saldo_cutoff_operasional.png'; 'budget-mingguan'='faros_budget_mingguan_operasional.png';
 'rencana-ar'='faros_rencana_ar_operasional.png'; 'rencana-ap'='faros_rencana_ap_operasional.png';
 'forecast'='faros_forecast_operasional.png'; 'funding-holding'='faros_funding_holding_operasional.png';
 'budget-vs-actual'='faros_budget_vs_actual_reference.png'; 'ringkasan'='faros_ringkasan_konsolidasi_reference.png'
}
foreach ($name in $mapping.Keys) {
 $reference=[System.Drawing.Image]::FromFile((Join-Path $refRoot $mapping[$name]))
 $actual=[System.Drawing.Image]::FromFile((Join-Path $outRoot ($name+'-actual.png')))
 $canvas=New-Object System.Drawing.Bitmap 1672,501
 $graphics=[System.Drawing.Graphics]::FromImage($canvas)
 $graphics.Clear([System.Drawing.Color]::White)
 $font=New-Object System.Drawing.Font 'Arial',12
 $graphics.DrawString(('REFERENCE - '+$name),$font,[System.Drawing.Brushes]::DarkGreen,8,5)
 $graphics.DrawString('ACTUAL - isolated Testing, existing app shell',$font,[System.Drawing.Brushes]::DarkGreen,844,5)
 $graphics.DrawImage($reference,0,30,836,471)
 $graphics.DrawImage($actual,836,30,836,471)
 $canvas.Save((Join-Path $outRoot ($name+'-comparison.png')),[System.Drawing.Imaging.ImageFormat]::Png)
 $font.Dispose(); $graphics.Dispose(); $canvas.Dispose(); $reference.Dispose(); $actual.Dispose()
}
