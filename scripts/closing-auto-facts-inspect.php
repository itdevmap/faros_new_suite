<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);
$f=json_decode(file_get_contents(__DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01/discovery-source-2-retry-1.json'),true);$d=json_decode(Illuminate\Support\Facades\Crypt::decryptString(Illuminate\Support\Facades\Storage::disk('local')->get('closing-automatic/'.$f['private_artifact_id'].'.enc')),true);
$out=array_intersect_key($d,array_flip(['sap_version','read_operations','first_journal_date','last_journal_date','journal_id_watermark']));
foreach(['CompanyService_GetCompanyInfo','CompanyService_GetAdminInfo']as$n){$p=strpos($d['metadata_xml'],$n);$out['metadata_excerpt'][$n]=$p===false?null:substr($d['metadata_xml'],max(0,$p-60),420);}
foreach(['JournalEntries','ChartOfAccounts','IncomingPayments','VendorPayments']as$n)$out['schema'][$n]=array_keys($d['schema']['entities'][$n]['properties']??[]);
$out['udf_cash_counts']=array_map(fn($v)=>count($v),$d['udf_and_cash_items']);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
