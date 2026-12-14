<?php

namespace App\Services\Parsing;

use DomainException;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Shared\OLERead;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/** Restricted BIFF reader. Never calculates formulas or follows external resources. */
class LegacyExcelReader
{
    public function inspect(string $path): void
    {
        try {
            $size=filesize($path);
            if (!$size || $size>config('intake.max_bytes')) throw new DomainException('INTAKE_XLS_INVALID');
            $bytes=file_get_contents($path);
            if (!str_starts_with($bytes,"\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) throw new DomainException('INTAKE_XLS_INVALID');
            // Reject executable/embedded OLE storages, including UTF-16 directory names.
            foreach (['_VBA_PROJECT','VBA','ObjectPool','Ole10Native','MBD','Macros'] as $name) {
                if(str_contains($bytes,mb_convert_encoding($name,'UTF-16LE','UTF-8'))) throw new DomainException('INTAKE_XLS_UNSAFE');
            }
            $ole=new OLERead; $ole->read($path); $stream=$ole->getStream($ole->wrkbook);
            if(!$stream || strlen($stream)>config('intake.max_expanded_bytes'))throw new DomainException('INTAKE_XLS_INVALID');
            $drawings=false;$pictures=0;$sheetOffsets=[];$finishedSheets=[];$activeSheet=null;
            for($offset=0,$length=strlen($stream);$offset+4<=$length;){
                $recordOffset=$offset;
                $header=unpack('vtype/vsize',substr($stream,$offset,4));
                if($header['type']===0 && $header['size']===0)break; // OLE sector padding.
                $offset+=4;
                if($offset+$header['size']>$length)throw new DomainException('INTAKE_XLS_INVALID');
                $body=substr($stream,$offset,$header['size']);$offset+=$header['size'];
                if($header['type']===0x0085){
                    if(strlen($body)<6)throw new DomainException('INTAKE_XLS_INVALID');
                    $sheetOffset=unpack('V',substr($body,0,4))[1];
                    if($sheetOffset<=$recordOffset || $sheetOffset>=$length || isset($sheetOffsets[$sheetOffset]))throw new DomainException('INTAKE_XLS_INVALID');
                    $sheetOffsets[$sheetOffset]=true;
                }
                if(isset($sheetOffsets[$recordOffset])){
                    if($header['type']!==0x0809 || strlen($body)<4 || unpack('v',substr($body,2,2))[1]!==0x0010)throw new DomainException('INTAKE_XLS_UNSAFE');
                    $activeSheet=$recordOffset;
                }
                if(in_array($header['type'],[0x0006,0x002f,0x0023,0x01b8],true))throw new DomainException('INTAKE_XLS_UNSAFE');
                if(in_array($header['type'],[0x00eb,0x00ec],true))$drawings=true;
                if($header['type']===0x005d){$this->assertStaticPicture($body);$pictures++;}
                if($header['type']===0x0085 && (strlen($body)<6 || ord($body[5])!==0))throw new DomainException('INTAKE_XLS_UNSAFE');
                if($header['type']===0x01ae && (strlen($body)!==4 || substr($body,2,2)!=="\x01\x04"))throw new DomainException('INTAKE_XLS_UNSAFE');
                if($header['type']===0x000a && $activeSheet!==null){
                    $finishedSheets[$activeSheet]=true;$activeSheet=null;
                    // The OLE stream may contain sector padding after the last sheet EOF.
                    if(count($finishedSheets)===count($sheetOffsets))break;
                }
            }
            if(!$sheetOffsets || count($finishedSheets)!==count($sheetOffsets))throw new DomainException('INTAKE_XLS_INVALID');
            if($drawings && !$pictures)throw new DomainException('INTAKE_XLS_UNSAFE');
        } catch (DomainException $e) { throw $e; }
        catch (\Throwable) { throw new DomainException('INTAKE_XLS_INVALID'); }
    }

    /** A plain picture CMO + END only; controls, linked pictures and OLE remain blocked. */
    private function assertStaticPicture(string $body): void
    {
        if(strlen($body)!==26)throw new DomainException('INTAKE_XLS_UNSAFE');
        $common=unpack('vtype/vsize/vobject',substr($body,0,6));
        $end=unpack('vtype/vsize',substr($body,22,4));
        if($common['type']!==0x0015 || $common['size']!==18 || $common['object']!==8
            || $end['type']!==0 || $end['size']!==0)throw new DomainException('INTAKE_XLS_UNSAFE');
    }

    public function extract(string $path, array $mapping, callable $progress): array
    {
        $this->inspect($path);$book=null;
        try {
            $reader=new Xls; $reader->setReadDataOnly(true); $reader->setIncludeCharts(false);
            $info=$reader->listWorksheetInfo($path);$index=(int)($mapping['sheet']??1)-1;
            if(count($info)>20 || !isset($info[$index]))throw new DomainException('PARSER_WORKSHEET_INVALID');
            $selected=$info[$index];
            if($selected['totalRows']>config('parsing.max_rows')+100)throw new DomainException('PARSER_ROW_LIMIT');
            if($selected['totalColumns']>201)throw new DomainException('PARSER_COLUMN_LIMIT');
            $reader->setLoadSheetsOnly([$selected['worksheetName']]);$book=$reader->load($path);$sheet=$book->getSheet(0);
            $records=[];$text=[];$count=0;
            foreach($sheet->getCellCollection()->getCoordinates() as $address){
                if(++$count>(config('parsing.max_rows')+100)*201)throw new DomainException('PARSER_ROW_LIMIT');
                [$column,$row]=Coordinate::coordinateFromString($address);$column=Coordinate::columnIndexFromString($column)-1;
                if($row>config('parsing.max_rows')+100 || $column>200)throw new DomainException('PARSER_COLUMN_LIMIT');
                $cell=$sheet->getCell($address);
                if(in_array($cell->getDataType(),[DataType::TYPE_FORMULA,DataType::TYPE_ERROR,DataType::TYPE_BOOL],true))throw new DomainException('PARSER_CELL_TYPE_UNSUPPORTED');
                $value=$cell->getValue();
                if(is_float($value)){
                    if(!is_finite($value) || abs($value)>=9007199254740992)throw new DomainException('PARSER_XLS_NUMBER_PRECISION');
                    $value=json_encode($value,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);
                    // Preserve native date/time fractions. Money precision is validated
                    // by the shared mapper/Decimal after the column is identified.
                    if(str_contains(strtolower($value),'e')) {
                        if(!preg_match('/^(-?)([0-9]+)(?:\.([0-9]+))?[eE]([+-]?[0-9]{1,3})$/D',$value,$parts))throw new DomainException('PARSER_XLS_NUMBER_PRECISION');
                        $whole=$parts[2];$fraction=$parts[3]??'';$position=strlen($whole)+(int)$parts[4];$digits=$whole.$fraction;
                        if(abs((int)$parts[4])>30)throw new DomainException('PARSER_XLS_NUMBER_PRECISION');
                        $value=$parts[1].($position<=0?'0.'.str_repeat('0',-$position).$digits:($position>=strlen($digits)?$digits.str_repeat('0',$position-strlen($digits)):substr($digits,0,$position).'.'.substr($digits,$position)));
                    }

                }
                $records[(int)$row][$column]=(string)($value??'');
            }
            ksort($records);$grid=[];
            foreach($records as $row=>$cells){$dense=array_fill(0,max(array_keys($cells))+1,'');foreach($cells as $column=>$value)$dense[$column]=$value;$grid[]=['source_row'=>$row,'cells'=>$dense,'page'=>1];$text[]=implode(' ',$dense);}
            $progress(1,1);
            return ['grid'=>$grid,'text'=>implode("\n",$text),'pages'=>1,'engine'=>'xls','date1904'=>$book->getExcelCalendar()===1904,'confidence'=>null];
        }catch(DomainException $e){throw $e;}
        catch(\Throwable){throw new DomainException('PARSER_XLS_INVALID');}
        finally{$book?->disconnectWorksheets();}
    }
}
