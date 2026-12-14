<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{StatementParser, StatementValidation};
use App\Services\Intake\FileValidator;
use DomainException;
use Tests\TestCase;
use ZipArchive;

class ExcelAutoMappingTest extends TestCase
{
    private function workbook(array $rows, array $mapping = [], bool $date1904 = false, bool $formula = false): array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-excel-qa-');
        try {
            copy(resource_path('fixtures/parsing/statement-valid.xlsx'),$path);
            $zip=new ZipArchive; $zip->open($path);
            $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach($rows as $n=>$cells){
                $xml.='<row r="'.($n+1).'">';
                foreach($cells as $i=>$value){
                    if($value===null)continue;
                    $address=chr(65+$i).($n+1);
                    $xml.='<c r="'.$address.'"'.(is_int($value)?'':' t="inlineStr"').'>';
                    if($formula && $n===count($rows)-1 && $i===0)$xml.='<f>1+1</f>';
                    $xml.=is_int($value)?'<v>'.$value.'</v>':'<is><t>'.htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is>';
                    $xml.='</c>';
                }$xml.='</row>';
            }$xml.='</sheetData></worksheet>';
            $zip->addFromString('xl/worksheets/sheet1.xml',$xml);
            if($date1904){$w=$zip->getFromName('xl/workbook.xml');$w=preg_replace('/<workbookPr[^>]*\/>/','',$w);$w=str_replace('<sheets>','<workbookPr date1904="1"/><sheets>',$w);$zip->addFromString('xl/workbook.xml',$w);}
            $zip->close();
            $this->assertSame('xlsx',app(FileValidator::class)->inspect($path,'statement.xlsx'));
            return app(StatementParser::class)->parse($path,'xlsx',['mode'=>'auto']+$mapping,static fn()=>null);
        }finally{unlink($path);}
    }

    private function rows(): array
    {
        return [['FAROS SYNTHETIC TEST ONLY'],['Account: QA00001234'],['Currency: IDR'],['Period Start: 2026-11-01'],['Period End: 2026-11-16'],['Opening Balance: 1000'],['Closing Balance: 1500'],['Tanggal','Keterangan','Debit','Credit','Saldo'],['2026-11-02','QA withdrawal',200,0,800],['2026-11-13','QA deposit',0,700,1500]];
    }

    private function xls(array $rows, bool $date1904 = false, bool $picture = false, bool $hyperlink = false): array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-biff-qa-');$png=null;
        $book=new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        try {
            if($date1904)$book->setExcelCalendar(1904);
            $sheet=$book->getActiveSheet();$sheet->setTitle('Mutasi');
            foreach($rows as $r=>$cells)foreach($cells as $c=>$value){if($value!==null)$sheet->setCellValue([$c+1,$r+1],$value);}
            if($picture){
                $png=tempnam(sys_get_temp_dir(),'faros-image-');
                file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a7XkAAAAASUVORK5CYII='));
                $image=new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing;$image->setPath($png);$image->setCoordinates('G1');$image->setWorksheet($sheet);
            }
            if($hyperlink)$sheet->getCell('G2')->setValue('External')->getHyperlink()->setUrl('https://example.invalid');
            $writer=new \PhpOffice\PhpSpreadsheet\Writer\Xls($book);$writer->setPreCalculateFormulas(false);$writer->save($path);
            $this->assertSame('xls',app(FileValidator::class)->inspect($path,'bank.xls'));
            return app(StatementParser::class)->parse($path,'xls',['mode'=>'auto','inventory_errors'=>true],static fn()=>null);
        }finally{$book->disconnectWorksheets();unlink($path);if($png&&is_file($png))unlink($png);}
    }

    public function test_genuine_biff_xls_auto_reads_and_validates(): void
    {
        $r=$this->xls($this->rows());$this->assertSame('xls',$r['engine']);$this->assertCount(2,$r['rows']);$this->assertSame('200.0000',$r['rows'][0]['debit']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_genuine_biff_xls_serial_dates_and_1904_work(): void
    {
        $rows=$this->rows();$rows[8][0]=44866;$rows[9][0]=44877;
        $r=$this->xls($rows,true);$this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_genuine_xls_formulas_are_rejected_before_parsing(): void
    {
        $rows=$this->rows();$rows[8][2]='=100+100';$this->expectException(DomainException::class);$this->expectExceptionMessage('INTAKE_XLS_UNSAFE');$this->xls($rows);
    }

    public function test_biff_money_fraction_remains_exact(): void
    {
        $rows=$this->rows();$rows[6]=['Closing Balance: 1499.9'];$rows[8][2]=200.1;$rows[8][4]=799.9;$rows[9][4]=1499.9;
        $r=$this->xls($rows);$this->assertSame('200.1000',$r['rows'][0]['debit']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_xls_datetime_fraction_is_a_date_without_rounding_money(): void
    {
        $rows=$this->rows();$rows[8][0]=46328.42013888889;$rows[9][0]=46339.99999;
        $r=$this->xls($rows);$this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_xls_static_picture_is_ignored_without_losing_transactions(): void
    {
        $r=$this->xls($this->rows(),false,true);$this->assertCount(2,$r['rows']);$this->assertSame('200.0000',$r['rows'][0]['debit']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_xls_picture_does_not_bypass_formula_rejection(): void
    {
        $rows=$this->rows();$rows[8][2]='=100+100';$this->expectException(DomainException::class);$this->expectExceptionMessage('INTAKE_XLS_UNSAFE');$this->xls($rows,false,true);
    }

    public function test_xls_picture_does_not_bypass_external_link_rejection(): void
    {
        $this->expectException(DomainException::class);$this->expectExceptionMessage('INTAKE_XLS_UNSAFE');$this->xls($this->rows(),false,true,true);
    }

    private function printedBankRows(bool $unknown = false): array
    {
        $header=[1=>'No',2=>'Tanggal',3=>'Deskripsi',5=>'Debet',7=>'Kredit',9=>'Saldo'];
        $rows=[[1=>'FAROS SYNTHETIC TEST ONLY'],[1=>'Nomor Rekening : QA00001234'],[1=>'Mata Uang : IDR'],[1=>'Periode : 1/11/2026 - 16/11/2026'],[1=>'Opening Balance: 1000'],[1=>'Closing Balance: 1500'],$header,
            [1=>1,2=>'2/11/2026',3=>'Synthetic withdrawal',5=>200,9=>800],
            [1=>2,2=>'13/11/2026',3=>'Synthetic deposit',7=>700,9=>1500],
            [9=>'Page 1 of 1'],$header,[1=>'Total Mutasi Debet : 200'],[1=>'Frekuensi Debet : 1'],[1=>'Total Mutasi Kredit : 700'],[1=>'Frekuensi Kredit : 1'],[6=>'Tanggal Cetak:',8=>'16/11/2026'],[6=>'Dicetak Oleh:',8=>'SYNTHETIC TEST ONLY']];
        if($unknown)$rows[]=[1=>'Unknown report line'];return $rows;
    }

    public function test_printed_xls_headers_unpadded_dates_and_footer_are_context_not_transactions(): void
    {
        $r=$this->xls($this->printedBankRows());$this->assertCount(2,$r['rows']);$this->assertTrue($this->quality($r)['validated']);
        $this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertSame('2/11/2026',$r['source_records'][7]['cells'][2]);
        $this->assertSame('EXCEL_REPORT_CONTEXT',$r['source_records'][10]['verified_context']);
    }

    public function test_xls_and_xlsx_without_printed_balances_require_matching_report_totals(): void
    {
        $rows=$this->printedBankRows();unset($rows[4],$rows[5]);$rows=array_values($rows);
        foreach(['xls','xlsx'] as $format){
            $r=$format==='xls'?$this->xls($rows):$this->workbook($rows);
            $this->assertSame('1000.0000',$r['metadata']['opening']);
            $this->assertSame('1500.0000',$r['metadata']['closing']);
            $this->assertSame(['opening','closing'],$r['balance_derivation']['fields']);
            $this->assertTrue($this->quality($r)['validated']);
        }
        $rows[9]=[1=>'Total Mutasi Debet : 201'];
        $r=$this->xls($rows);$this->assertNull($r['metadata']['opening']);$this->assertFalse($this->quality($r)['validated']);
    }

    public function test_unknown_xls_report_line_is_not_silently_discarded(): void
    {
        $r=$this->xls($this->printedBankRows(true));$this->assertFalse($this->quality($r)['validated']);$this->assertCount(3,$r['rows']);
    }

    private function quality(array $r): array
    {
        $a=(new BankAccount)->forceFill(['id'=>99012,'company_id'=>99012,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);
        return app(StatementValidation::class)->check($a,$r,$r['rows']);
    }

    public function test_excel_auto_preserves_exact_rows_metadata_and_validation(): void
    {
        $r=$this->workbook($this->rows(),['inventory_errors'=>true]);
        $this->assertTrue($this->quality($r)['validated']);
        $this->assertSame('xlsx',$r['engine']);$this->assertSame('worksheet',$r['auto_mapping']['delimiter']);
        $this->assertSame(8,$r['auto_mapping']['header_row']);$this->assertSame(9,$r['rows'][0]['source_row']);
        $this->assertSame('200.0000',$r['rows'][0]['debit']);$this->assertSame('700.0000',$r['rows'][1]['credit']);
        $this->assertCount(10,$r['source_records']);
    }

    public function test_native_excel_serial_dates_use_1900_calendar(): void
    {
        $rows=$this->rows();$rows[8][0]=46328;$rows[9][0]=46339;
        $r=$this->workbook($rows);$this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_native_excel_serial_dates_use_1904_calendar(): void
    {
        $rows=$this->rows();$rows[8][0]=44866;$rows[9][0]=44877;
        $r=$this->workbook($rows,[],true);$this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertTrue($this->quality($r)['validated']);
    }

    public function test_combined_amount_and_db_cr_in_bank_layout_are_reused(): void
    {
        $rows=$this->rows();$rows[7]=['Tanggal','Keterangan','Jumlah','DB/CR','Saldo'];$rows[8]=['02/11','QA withdrawal',200,'DB',800];$rows[9]=['13/11','QA deposit',700,'CR',1500];
        $r=$this->workbook($rows);$this->assertTrue($this->quality($r)['validated']);$this->assertTrue($r['auto_mapping']['combined_amount']);
    }

    public function test_missing_period_never_becomes_valid_from_transaction_dates(): void
    {
        $rows=$this->rows();$rows[3]=['SYNTHETIC'];$rows[4]=[];
        $r=$this->workbook($rows);$this->assertNull($r['metadata']['period_start']);$this->assertFalse($this->quality($r)['validated']);
    }

    public function test_formula_cannot_be_evaluated_or_auto_mapped(): void
    {
        $this->expectException(DomainException::class);$this->expectExceptionMessage('PARSER_FORMULA_NOT_SUPPORTED');$this->workbook($this->rows(),[],false,true);
    }

    public function test_missing_sheet_does_not_fallback_to_a_different_sheet(): void
    {
        $this->expectException(DomainException::class);$this->expectExceptionMessage('PARSER_WORKSHEET_INVALID');$this->workbook($this->rows(),['sheet'=>20]);
    }

    public function test_native_dates_with_explicit_text_date_order_work(): void
    {
        $rows=$this->rows();$rows[8][0]=46328;$rows[9][0]=46339;
        $r=$this->workbook($rows,['date_order'=>'dmy']);$this->assertSame('2026-11-02',$r['rows'][0]['date']);$this->assertTrue($this->quality($r)['validated']);
    }
}
