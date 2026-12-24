<?php
/** Minimize synthetic failure captures; originals remain encrypted, outcomes unchanged. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2)exit(2);
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$dir=__DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';
if(is_file($dir.'/test-capture-privacy.json'))exit(3);
$files=[];$tokens=[];
foreach(glob($dir.'/*')as$path){
    if(!is_file($path)||!preg_match('/\.(?:xml|txt|json)$/D',$path))continue;
    $bytes=file_get_contents($path);$encoding=str_starts_with($bytes,"\xff\xfe")?'UTF-16LE':'UTF-8';
    $text=$encoding==='UTF-16LE'?mb_convert_encoding(substr($bytes,2),'UTF-8','UTF-16LE'):$bytes;
    $normalized=html_entity_decode(str_replace('\\"','"',$text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    preg_match_all('/name=["\']csrf-token["\']\s+content=["\']([^"\']+)["\']/i',$normalized,$matches);
    foreach($matches[1]as$token)if(preg_match('/^[a-zA-Z0-9]{20,100}$/D',$token))$tokens[$token]=true;
    preg_match_all('/<input[^>]*name=["\'](?:_token|_source_revision)["\'][^>]*value=["\']([^"\']+)["\']/i',$normalized,$matches);
    foreach($matches[1]as$token)if(preg_match('/^[a-zA-Z0-9_-]{20,200}$/D',$token))$tokens[$token]=true;
    $files[$path]=[$bytes,$text,$encoding];
}
$records=[];
foreach($files as$path=>[$bytes,$text,$encoding]){
    $safe=str_replace(array_keys($tokens),'REDACTED_TEST_TOKEN',$text);
    if($safe===$text)continue;
    $id=(string)Illuminate\Support\Str::uuid();Illuminate\Support\Facades\Storage::disk('local')->put('closing-automatic-test-captures/'.$id.'.enc',Illuminate\Support\Facades\Crypt::encryptString($bytes));
    $output=$encoding==='UTF-16LE'?"\xff\xfe".mb_convert_encoding($safe,'UTF-16LE','UTF-8'):$safe;
    file_put_contents($path,$output);
    $records[]=['file'=>basename($path),'private_artifact_id'=>$id,'original_sha256'=>hash('sha256',$bytes),'redacted_sha256'=>hash('sha256',$output)];
}
$audit=app(App\Services\AuditTrailService::class)->append('closing','closing.test_capture_minimized','engineering_evidence',null,$actor->id,
    after:['checksum'=>hash('sha256',json_encode($records,JSON_THROW_ON_ERROR)),'status'=>'SYNTHETIC_TEST_TOKENS_REDACTED','counts'=>['files'=>count($records),'tokens'=>count($tokens)]]);
file_put_contents($dir.'/test-capture-privacy.json',json_encode(['at'=>gmdate('c'),'audit_id'=>$audit,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($audit),'synthetic_only'=>true,'outcomes_changed'=>false,'records'=>$records],JSON_PRETTY_PRINT));
echo json_encode(['files_minimized'=>count($records),'tokens'=>count($tokens),'outcomes_changed'=>false]);
