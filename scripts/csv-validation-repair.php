<?php
// Exact two user-reported originals only. Default dry-run; --request uses normal permission/audit/queue path.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{StatementImport,User};
use App\Services\AccessControl;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\{StatementParser,StatementParsing,StatementValidation,ParsingProgress};
use Ramsey\Uuid\Uuid;
$out=['at'=>gmdate('c'),'documents'=>[],'mode'=>in_array('--request',$argv,true)?'authorized-reparse-request':'read-only-dry-run'];
foreach(['90a5e2a8-edb3-4c44-a464-62ba166653bf','fc2ce206-897e-4abf-a365-4733644ada3d'] as $id){
    $i=StatementImport::findOrFail($id);
    if(in_array('--account=3',$argv,true)&&$i->bank_account_id!==3){continue;}
    if(in_array('--account=4',$argv,true)&&$i->bank_account_id!==4){continue;}
    if(!$app->environment('local')||$i->company_id!==1||$i->environment!=='Production'||!in_array($i->bank_account_id,[3,4],true)){throw new RuntimeException('REPAIR_SCOPE_REFUSED');}
    $actor=User::findOrFail($i->actor_id);
    app(AccessControl::class)->authorize($actor,'bank.statement.upload',$i->company_id);
    $account=app(StatementParsing::class)->ready($i);
    $mapping=['mode'=>'auto'];
    // Separate explicit user replies confirm DD/MM/YYYY for each original import.
    $mapping['date_order']='dmy';
    $data=['id'=>$id,'bank_account_id'=>$i->bank_account_id,'mapping'=>$mapping];
    if($out['mode']==='authorized-reparse-request'){
        $key=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'faros:csv-validation-repair:20261211:'.$id.':'.json_encode($mapping));
        if(in_array('--content-recheck',$argv,true)){
            if($i->bank_account_id!==4){throw new RuntimeException('CONTENT_RECHECK_SCOPE_REFUSED');}
            $key=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'faros:bank-csv-content:20261211:'.$id.':'.json_encode($mapping));
        }
        $run=app(StatementParsing::class)->request($actor,$id,['request_key'=>$key,'mapping'=>$mapping]);
        $data['run_id']=$run->id;$data['run_status']=$run->status;
    }else{
        try{
            $r=app(StatementParser::class)->parse(app(StatementIntake::class)->privatePath($i),'csv',$mapping+['inventory_errors'=>true],static fn()=>null);
            $v=app(StatementValidation::class)->check($account,$r,$r['rows']);
            $data['rows']=count($r['rows']);$data['checks']=$v['checks'];$data['score']=app(ParsingProgress::class)->score($v['checks']);
            $data['unresolved_rows']=array_values(array_map(fn($row)=>['source_row'=>$row['source_row'],'errors'=>$row['errors']],array_filter($r['rows'],fn($row)=>!empty($row['errors']))));
            $data['source_metadata_present']=array_map(fn($value)=>$value!==null,array_intersect_key($r['metadata'],array_flip(['account','currency','period_start','period_end','opening','closing'])));
            $data['read_status']='completed';
            if(in_array('--structure',$argv,true)) {
                $source=app(App\Services\Parsing\SourceExtractor::class)->extract(app(StatementIntake::class)->privatePath($i),'csv',['delimiter'=>'comma'],static fn()=>null);
                $header=$r['auto_mapping']['header_row'];
                $data['header_tokens']=array_map(fn($value)=>preg_match('/^[a-zA-Z \/._-]{1,40}$/D',$value)?$value:'unrecognized_header',$source['grid'][$header-1]['cells']);
                $first=$source['grid'][$header]['cells'];
                $data['first_row_cell_shapes']=array_map(fn($value)=>['shape'=>preg_match('/^\x27?\d{2}\/\d{2}\/\d{4}$/D',$value)?preg_replace('/\d/','9',$value):preg_replace('/[a-zA-Z]/','A',preg_replace('/\d/','9',$value)),'direction_tokens'=>preg_match_all('/(?:\bDB\b|\bCR\b|\bD\b|\bC\b)/i',$value,$matches)?$matches[0]:[]],$first);
                // Description shapes are unnecessary for diagnostics: suppress that column entirely.
                foreach($data['header_tokens'] as $index=>$name){if(preg_match('/description|keterangan|narration|deskripsi|uraian/i',$name))unset($data['first_row_cell_shapes'][$index]);}
            }
        }catch(DomainException $e){$data['read_status']='failed';$data['error_code']=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REPAIR_READ_FAILED';}
    }
    $out['documents'][]=$data;
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
