param([Parameter(Mandatory=$true)][string]$InputPath,[Parameter(Mandatory=$true)][string]$OutputPath,[ValidateRange(1,50)][int]$Page=1)
$ErrorActionPreference='Stop'
$renderStage='INITIALIZE'
try {
    Add-Type -AssemblyName System.Runtime.WindowsRuntime
    $null=[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
    $null=[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
    $null=[Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
    $generic=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {$_.Name -eq 'AsTask' -and $_.IsGenericMethodDefinition -and $_.GetGenericArguments().Count -eq 1 -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1'} | Select-Object -First 1
    $action=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {$_.Name -eq 'AsTask' -and -not $_.IsGenericMethod -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'} | Select-Object -First 1
    function Await-PdfResult($Operation,[Type]$Type){return $generic.MakeGenericMethod($Type).Invoke($null,@($Operation)).GetAwaiter().GetResult()}
    $renderStage='READ'
    $file=Await-PdfResult ([Windows.Storage.StorageFile]::GetFileFromPathAsync([System.IO.Path]::GetFullPath($InputPath))) ([Windows.Storage.StorageFile])
    $pdf=Await-PdfResult ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
    if($pdf.PageCount -gt 50 -or $Page -gt $pdf.PageCount){throw 'Page limit'}
    $pageObject=$pdf.GetPage([uint32]($Page-1));$stream=[Windows.Storage.Streams.InMemoryRandomAccessStream]::new()
    try{
        $options=[Windows.Data.Pdf.PdfPageRenderOptions]::new();$width=1400.0;$height=$pageObject.Size.Height/$pageObject.Size.Width*$width
        if($height -gt 4000){$width=$width*4000/$height;$height=4000}
        $options.DestinationWidth=[uint32]$width;$options.DestinationHeight=[uint32]$height
        $renderStage='RENDER'
        $null=$action.Invoke($null,@($pageObject.RenderToStreamAsync($stream,$options))).GetAwaiter().GetResult();$stream.Seek(0)
        $reader=[Windows.Storage.Streams.DataReader]::new($stream.GetInputStreamAt(0))
        try{$null=Await-PdfResult ($reader.LoadAsync([uint32]$stream.Size)) ([uint32]);$bytes=[byte[]]::new([int]$stream.Size);$reader.ReadBytes($bytes);$renderStage='WRITE';[System.IO.File]::WriteAllBytes($OutputPath,$bytes)}finally{$reader.Dispose()}
    }finally{$pageObject.Dispose();$stream.Dispose()}
    exit 0
}catch{[Console]::Error.WriteLine('PDF_PREVIEW_FAILED_'+$renderStage);exit 1}
