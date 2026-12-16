<?php
namespace App\Services\Parsing;

use App\Models\{AuditEvent,BankStatement,StatementImport,StatementParseRun,User};
use App\Services\{AccessControl,AuditTrailService};
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};

/** Versioned upload intent, stored in existing signed audit and pinned by each immutable parse attempt. */
class StatementUploadPeriod
{
    public function validate(array $input): array
    {
        $d=Validator::make($input,['start'=>['required','date_format:Y-m-d'],'end'=>['required','date_format:Y-m-d','after_or_equal:start','before_or_equal:'.now('Asia/Jakarta')->toDateString()]])->validate();
        if(CarbonImmutable::parse($d['start'])->diffInDays(CarbonImmutable::parse($d['end']))>366)throw new DomainException('PARSER_PERIOD_SOURCE_CONFLICT');
        return $d;
    }

    public function record(User $actor,StatementImport $source,array $input): array
    {
        app(AccessControl::class)->authorize($actor,'bank.statement.upload',$source->company_id);
        $d=$this->validate($input);
        return DB::transaction(function()use($actor,$source,$d){
            app(AccessControl::class)->lockForMutation($actor,'bank.statement.upload',$source->company_id);
            $i=StatementImport::whereKey($source->id)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor,'bank.statement.upload',$i->company_id);
            $prior=$this->read($i);
            if($prior && $prior['start']===$d['start'] && $prior['end']===$d['end'])return $prior;
            if(BankStatement::where('approved_import_id',$i->id)->exists())throw new DomainException('PARSER_APPROVED_SOURCE_LOCKED');
            if(StatementParseRun::where('statement_import_id',$i->id)->whereIn('status',['queued','running'])->exists())throw new DomainException('PARSER_ALREADY_PENDING');
            $id=app(AuditTrailService::class)->append('intake','import.period_selected','statement_import',$i->id,$actor->id,$i->company_id,
                after:['checksum'=>$i->checksum,'environment'=>$i->environment,'label'=>$d['start'].'/'.$d['end'],'version'=>($prior['version']??0)+1,'reason_code'=>'USER_SELECTED_UPLOAD_PERIOD']);
            return $this->decode($i,AuditEvent::findOrFail($id));
        },3);
    }

    public function read(StatementImport $source): ?array
    {
        $event=AuditEvent::where('module','intake')->where('action','import.period_selected')->where('entity_type','statement_import')->where('entity_id',$source->id)->orderByDesc('sequence')->first();
        return $event?$this->decode($source,$event):null;
    }

    private function decode(StatementImport $source,AuditEvent $event): array
    {
        $d=$event->after_data;
        if($event->module!=='intake'||$event->action!=='import.period_selected'||$event->entity_type!=='statement_import'||$event->entity_id!==$source->id
            ||$event->company_id!==$source->company_id||($d['checksum']??null)!==$source->checksum||($d['environment']??null)!==$source->environment
            ||!preg_match('~^([0-9]{4}-[0-9]{2}-[0-9]{2})/([0-9]{4}-[0-9]{2}-[0-9]{2})$~D',$d['label']??'',$m)
            ||!app(AuditTrailService::class)->authenticate($event->id))throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        $range=$this->validate(['start'=>$m[1],'end'=>$m[2]]);
        return $range+['event_id'=>$event->id,'version'=>(int)$d['version']];
    }

    private function pinned(StatementParseRun $run): ?array
    {
        $selection=$run->mapping['upload_period']??null;
        if($selection===null)return null;
        $source=StatementImport::findOrFail($run->statement_import_id);
        $event=AuditEvent::find($selection['event_id']??'');
        if(!$event||$run->source_checksum!==$source->checksum)throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        $expected=$this->decode($source,$event);ksort($expected);ksort($selection);
        if($expected!==$selection)throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        return $expected;
    }

    public function apply(StatementParseRun $run,array $result): array
    {
        $p=$this->pinned($run);if(!$p)return $result;
        $original=['start'=>$result['metadata']['period_start'],'end'=>$result['metadata']['period_end']];
        $missing=$original['start']===null&&$original['end']===null;
        $conflict=(!$missing&&($original['start']!==$p['start']||$original['end']!==$p['end']))
            ||(isset($result['coverage_month'])&&(substr($p['start'],0,7)!==$result['coverage_month']||substr($p['end'],0,7)!==$result['coverage_month']));
        if($missing){$result['metadata']['period_start']=$p['start'];$result['metadata']['period_end']=$p['end'];}
        $result['upload_period']=$p+['basis'=>'user_selected_upload','source_period'=>$original,'conflict'=>$conflict];
        return $result;
    }

    public function verify(StatementParseRun $run,array $result): void
    {
        $p=$this->pinned($run);
        if(!$p){if(isset($result['upload_period']))throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');return;}
        $proof=$result['upload_period']??null;
        if(!is_array($proof)||!isset($proof['source_period'])||array_keys($proof['source_period'])!==['start','end'])throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        $original=$result;$original['metadata']['period_start']=$proof['source_period']['start'];$original['metadata']['period_end']=$proof['source_period']['end'];unset($original['upload_period']);
        $rebuilt=$this->apply($run,$original);$expected=$rebuilt['upload_period'];ksort($expected);ksort($proof);
        if($expected!==$proof||$rebuilt['metadata']!==$result['metadata'])throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
    }
}
