<?php

namespace App\Services\Parsing;

use App\Models\{AuditEvent, StatementImport, StatementParseRun};
use App\Services\AuditTrailService;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;

/** User-confirmed headerless layout, not an inferred or bank-certified schema. */
class MaybankCsvLayout
{
    public const NAME = 'maybank_23_v1';

    public function assertEvidence(StatementParseRun $run): void
    {
        $event = AuditEvent::where('entity_id',$run->id)->where('action','parse.layout_confirmed')->first();
        $mapping = $run->mapping;
        if (!isset($mapping['layout']) && !$event) return;
        $source = StatementImport::findOrFail($run->statement_import_id);
        $account = app(StatementParsing::class)->ready($source);
        if (($mapping['layout']??null)!==self::NAME || ($mapping['layout_confirmed']??null)!==true
            || ($mapping['mode']??null)!=='auto' || $source->format!=='csv' || $account->bank_code!=='MAYBANK'
            || $run->source_checksum!==$source->checksum || !$event || $event->actor_id!==$run->actor_id
            || $event->company_id!==$source->company_id || ($event->after_data['label']??null)!==self::NAME
            || ($event->after_data['checksum']??null)!==$this->checksum($run)
            || !app(AuditTrailService::class)->authenticate($event->id)) throw new DomainException('PARSER_LAYOUT_EVIDENCE_INVALID');
    }

    public function checksum(StatementParseRun $run): string
    {
        return hash('sha256',json_encode([$run->statement_import_id,$run->source_checksum,
            app(StatementParsing::class)->mappingChecksum($run->mapping)],JSON_THROW_ON_ERROR));
    }

    private function date(string $value,string $format): string
    {
        try {$date=CarbonImmutable::createFromFormat('!'.$format,$value,'UTC');
            if($date && $date->format($format)===$value)return $date->toDateString();
        } catch (\Throwable) {}
        throw new DomainException('PARSER_DATE_AMBIGUOUS');
    }

    private function amount(string $value): string
    {
        $value=trim($value);
        if(!preg_match('/^-?(?:(?:\d{1,3}(?:,\d{3})+|\d+))?\.\d{2}$/D',$value))throw new DomainException('PARSER_NUMBER_AMBIGUOUS');
        if(str_starts_with($value,'.'))$value='0'.$value;
        return Decimal::of($value,'international');
    }

    public function resolve(#[\SensitiveParameter] string $path,array $mapping,callable $progress): array
    {
        if(($mapping['layout']??null)!==self::NAME || ($mapping['layout_confirmed']??null)!==true)
            throw new DomainException('PARSER_LAYOUT_CONFIRMATION_REQUIRED');
        $source=app(SourceExtractor::class)->extract($path,'csv',['delimiter'=>'comma'],$progress);
        $original=$source['grid'];$rows=array_values(array_filter($original,fn($row)=>array_filter($row['cells'],fn($v)=>trim($v)!=='')));
        if(!$rows)throw new DomainException('PARSER_MAPPING_REQUIRED');
        $meta=null;$canonical=[['source_row'=>0,'page'=>1,'cells'=>['Date','Description','Debit','Credit','Balance']]];
        foreach($rows as $row){
            $c=array_map('trim',$row['cells']);
            if(count($c)!==23 || $c[1]!=='Current Account' || !preg_match('/^[A-Z]{3}$/D',$c[3]))throw new DomainException('PARSER_LAYOUT_SHAPE');
            // Only the literal quoting wrapper around a full numeric identity is removed.
            $account=preg_match('/^"(\d{6,34})"$/D',$c[0],$m)?$m[1]:$c[0];
            if(!preg_match('/^\d{6,34}$/D',$account))throw new DomainException('PARSER_LAYOUT_SHAPE');
            $start=$this->date($c[4],'Y-m-d');$end=$this->date($c[5],'Y-m-d');
            if($start>$end || CarbonImmutable::parse($start)->diffInDays($end)>366)throw new DomainException('PARSER_DATE_AMBIGUOUS');
            $current=[$account,$c[3],$start,$end,$this->amount($c[8]),$this->amount($c[9])];
            if($meta!==null && $meta!==$current)throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
            $meta=$current;$dates=[];
            $formats=match($mapping['date_order']??'auto'){'dmy'=>['d/m/Y'],'mdy'=>['m/d/Y'],'ymd'=>['Y-m-d'],'auto'=>['d/m/Y','m/d/Y'],default=>throw new DomainException('PARSER_DATE_AMBIGUOUS')};
            foreach($formats as $format){try{$date=$this->date($c[12],$format);if($date>=$start && $date<=$end)$dates[$date]=$date;}catch(DomainException){}}
            if(count($dates)!==1)throw new DomainException('PARSER_DATE_AMBIGUOUS');
            if($c[14]==='')throw new DomainException('PARSER_LAYOUT_SHAPE');
            // Unverified auxiliary columns are retained in original inventory, never used as financial references.
            $canonical[] = array_replace($row,['cells'=>[array_values($dates)[0],$c[14],$this->amount($c[16]),$this->amount($c[17]),$this->amount($c[22])]]);
        }
        $dates=array_column(array_column(array_slice($canonical,1),'cells'),0);$asc=$dates;sort($asc);$desc=$dates;rsort($desc);
        if($dates!==$asc && $dates!==$desc)throw new DomainException('PARSER_ORDER_AMBIGUOUS');
        $source['grid']=$canonical;
        $source['text']="Account: {$meta[0]}\nCurrency: {$meta[1]}\nPeriod Start: {$meta[2]}\nPeriod End: {$meta[3]}\nOpening Balance: {$meta[4]}\nClosing Balance: {$meta[5]}";
        return ['source'=>$source,'source_records'=>$original,'source_headers'=>[],
            'mapping'=>array_merge($mapping,['columns'=>[],'date_format'=>'Y-m-d','amount_locale'=>'plain','order'=>$dates===$asc?'ascending':'descending']),
            'metadata_mapping'=>['date_format'=>'Y-m-d','amount_locale'=>'plain'],
            'detection'=>['mode'=>'auto','delimiter'=>'comma','source_format'=>'csv','header_row'=>0,'layout'=>self::NAME,
                'layout_provenance'=>'USER_CONFIRMED_HEADERLESS','amount_locale'=>'international','order'=>$dates===$asc?'ascending':'descending',
                'date_order'=>$mapping['date_order']??'period_constrained','combined_amount'=>false,'year_from_source_period'=>false,
                'fields'=>['date','description','debit','credit','balance']]];
    }
}
