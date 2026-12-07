param(
    [Parameter(Mandatory=$true)][string]$InputPath,
    [Parameter(Mandatory=$true)][string]$OutputPath,
    [Parameter(Mandatory=$true)][string]$ProgressPath,
    [ValidateSet('pdf','image')][string]$InputFormat='pdf',
    [string]$Language='en-US',
    [ValidateRange(1,50)][int]$MaxPages=50
)
$ErrorActionPreference='Stop'
$utf8Encoding=[System.Text.UTF8Encoding]::new($false)
try {
    Add-Type -AssemblyName System.Runtime.WindowsRuntime
    $null=[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
    $null=[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
    $null=[Windows.Media.Ocr.OcrEngine,Windows.Foundation,ContentType=WindowsRuntime]
    $null=[Windows.Graphics.Imaging.BitmapDecoder,Windows.Graphics.Imaging,ContentType=WindowsRuntime]
    $null=[Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
    $null=[Windows.Globalization.Language,Windows.Globalization,ContentType=WindowsRuntime]
    $taskMethod=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {$_.Name -eq 'AsTask' -and $_.IsGenericMethodDefinition -and $_.GetGenericArguments().Count -eq 1 -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1'} | Select-Object -First 1
    $actionMethod=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {$_.Name -eq 'AsTask' -and -not $_.IsGenericMethod -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'} | Select-Object -First 1
    function Await-Result($Operation,[Type]$ResultType) {
        $task=$taskMethod.MakeGenericMethod($ResultType).Invoke($null,@($Operation))
        return $task.GetAwaiter().GetResult()
    }
    function Await-Action($Operation) {
        $task=$actionMethod.Invoke($null,@($Operation));$null=$task.GetAwaiter().GetResult()
    }
    function Save-Progress([int]$Done,[int]$Total) {
        [System.IO.File]::WriteAllText($ProgressPath,(@{pages_done=$Done;pages_total=$Total}|ConvertTo-Json -Compress),$utf8Encoding)
    }
    $recognizer=[Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage([Windows.Globalization.Language]::new($Language))
    if($null -eq $recognizer){throw 'OCR language unavailable'}
    $inputFile=Await-Result ([Windows.Storage.StorageFile]::GetFileFromPathAsync([System.IO.Path]::GetFullPath($InputPath))) ([Windows.Storage.StorageFile])
    $pages=@();$pdf=$null
    if($InputFormat -eq 'pdf'){$pdf=Await-Result ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($inputFile)) ([Windows.Data.Pdf.PdfDocument]);$count=[int]$pdf.PageCount}else{$count=1}
    if($count -lt 1 -or $count -gt $MaxPages){throw 'OCR page limit'}
    Save-Progress 0 $count
    for($pageIndex=0;$pageIndex -lt $count;$pageIndex++){
        $stream=$bitmap=$page=$null
        try{
            if($InputFormat -eq 'pdf'){
                $page=$pdf.GetPage([uint32]$pageIndex);$stream=[Windows.Storage.Streams.InMemoryRandomAccessStream]::new()
                $options=[Windows.Data.Pdf.PdfPageRenderOptions]::new();$width=1800.0;$height=$page.Size.Height/$page.Size.Width*$width;$max=[Windows.Media.Ocr.OcrEngine]::MaxImageDimension
                if($height -gt $max){$width=$width*$max/$height;$height=$max}
                $options.DestinationWidth=[uint32]$width;$options.DestinationHeight=[uint32]$height
                Await-Action ($page.RenderToStreamAsync($stream,$options));$stream.Seek(0)
            }else{$stream=Await-Result ($inputFile.OpenReadAsync()) ([Windows.Storage.Streams.IRandomAccessStreamWithContentType])}
            $decoder=Await-Result ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
            $bitmap=Await-Result ($decoder.GetSoftwareBitmapAsync([Windows.Graphics.Imaging.BitmapPixelFormat]::Bgra8,[Windows.Graphics.Imaging.BitmapAlphaMode]::Premultiplied)) ([Windows.Graphics.Imaging.SoftwareBitmap])
            $result=Await-Result ($recognizer.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
            $lines=@();foreach($line in $result.Lines){$lines+=@{text=$line.Text;words=@($line.Words|ForEach-Object{@{text=$_.Text;x=$_.BoundingRect.X;y=$_.BoundingRect.Y;width=$_.BoundingRect.Width;height=$_.BoundingRect.Height}})}}
            $pages+=@{page=$pageIndex+1;text=($lines|ForEach-Object{$_.text}) -join "`n";lines=$lines;confidence=$null}
            Save-Progress ($pageIndex+1) $count
        }finally{if($bitmap){$bitmap.Dispose()};if($page){$page.Dispose()};if($stream){$stream.Dispose()}}
    }
    [System.IO.File]::WriteAllText($OutputPath,(@{engine='Windows.Media.Ocr';language=$recognizer.RecognizerLanguage.LanguageTag;pages=$pages;page_count=$count;confidence=$null}|ConvertTo-Json -Depth 10 -Compress),$utf8Encoding)
    exit 0
}catch{
    # Never emit the document, path, provider response, or exception arguments to worker logs.
    [Console]::Error.WriteLine('OCR_NATIVE_FAILED');exit 1
}
