<?php

namespace App\Services\Parsing;

use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;

/** Local, deterministic CSV adapter. No financial evidence or approval is inferred. */
class CsvAutoMapper
{
    private const ALIASES = [
        'date' => ['date', 'txn date', 'tanggal', 'transaction date', 'tanggal transaksi', 'posting date', 'booking date'],
        'description' => ['description', 'narration', 'keterangan', 'deskripsi', 'uraian'],
        'reference' => ['reference', 'ref', 'referensi', 'no ref', 'nomor referensi', 'reference no', 'reference number'],
        'currency' => ['currency', 'crrency', 'ccy', 'mata uang'],
        'debit' => ['debit', 'debet', 'withdrawal', 'uang keluar'],
        'credit' => ['credit', 'kredit', 'deposit', 'uang masuk'],
        'balance' => ['balance', 'saldo', 'saldo akhir', 'running balance'],
        'amount' => ['amount', 'jumlah', 'mutasi', 'nominal'],
        'direction' => ['db cr', 'debit credit', 'd c', 'tipe', 'type', 'direction'],
        'native_id' => ['transaction id', 'bank transaction id', 'id transaksi'],
    ];

    private function name(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[_.\/()-]+/u', ' ', mb_strtolower(trim($s, " \t\r\n\xEF\xBB\xBF")))));
    }

    private function columns(array $cells): ?array
    {
        $columns = [];
        $report=$this->repeatedMetadataColumns($cells);
        foreach (self::ALIASES as $field => $names) {
            $hits = [];
            foreach ($cells as $i => $cell) {
                if($field==='date' && $report && $i!==$report['posting_date'])continue;
                if (in_array($this->name($cell), $names, true)) {
                    $hits[] = $i;
                }
            }
            if (count($hits) > 1) {
                // Do not mistake a narrative row for a header, but never accept duplicate required headers.
                if (count(array_intersect(array_map(fn ($c) => $this->name($c), $cells), ['date', 'tanggal', 'tanggal transaksi', 'saldo', 'balance'])) >= 2) {
                    throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
                }

                return null;
            }
            if ($hits) {
                $columns[$field] = $hits[0];
            }
        }

        return isset($columns['date'],$columns['balance']) && (isset($columns['debit'],$columns['credit']) || isset($columns['amount'])) ? $columns : null;
    }

    public function resolve(#[\SensitiveParameter] string $path, array $mapping, callable $progress, string $format = 'csv'): array
    {
        if (isset($mapping['layout'])) {
            if ($format!=='csv') throw new DomainException('PARSER_LAYOUT_SHAPE');
            return app(MaybankCsvLayout::class)->resolve($path,$mapping,$progress);
        }
        $inventory = ($mapping['inventory_errors'] ?? false) === true;
        $candidates = [];
        if (in_array($format, ['xlsx', 'xls'], true)) {
            $source = app(SourceExtractor::class)->extract($path, $format, $mapping, $progress);
            $namedExcel = app(CimbExcelLayout::class)->adapt($source);
            if ($namedExcel) $source = $namedExcel['source'];
            foreach (array_slice($source['grid'], 0, 100) as $index => $record) {
                if ($columns = $this->columns($record['cells'])) {
                    $candidates[] = ['worksheet', $index, $columns];
                    break;
                }
            }
        } elseif ($format === 'csv') {
            foreach (['comma' => ',', 'semicolon' => ';', 'tab' => "\t"] as $label => $separator) {
                $h = fopen($path, 'rb');
                if (fread($h, 3)!=="\xEF\xBB\xBF") rewind($h);
                try {
                    for ($n = 0; $n < 100 && ($cells = fgetcsv($h, null, $separator, '"', '')) !== false; $n++) {
                        if ($columns = $this->columns(array_map(fn ($v) => (string) $v, $cells))) {
                            $candidates[] = [$label, $n, $columns];
                            break;
                        }
                    }
                } finally {
                    fclose($h);
                }
            }
        } else { throw new DomainException('PARSER_FORMAT_UNSUPPORTED'); }
        if (count($candidates) !== 1) {
            throw new DomainException(count($candidates) ? 'PARSER_AMBIGUOUS_COLUMNS' : 'PARSER_MAPPING_REQUIRED');
        }
        [$delimiter,$header,$columns] = $candidates[0];
        $source ??= app(SourceExtractor::class)->extract($path, 'csv', ['delimiter' => $delimiter], $progress);
        $grid = $source['grid'];
        if (in_array($format, ['xlsx','xls'], true)) {
            foreach ($grid as $index => &$record) {
                if ($index <= $header) continue;
                $cells=$record['cells'];$nonempty=array_values(array_filter(array_map('trim',$cells),fn($v)=>$v!==''));
                $sameHeader=array_map('trim',$cells)===array_map('trim',$grid[$header]['cells']);
                $dateEmpty=trim($cells[$columns['date']]??'')==='';
                $reportContext=$dateEmpty && ((count($nonempty)===1 && preg_match('/^(?:Page\s*:?\s*\d+(?:\s*(?:of|\/)\s*\d+)?|(?:Total Mutasi|Frekuensi) (?:Debet|Kredit)\s*:\s*[0-9.,]+)$/iD',$nonempty[0]))
                    || (count($nonempty)===2 && in_array($nonempty[0],['Tanggal Cetak:','Dicetak Oleh:'],true)));
                if ($sameHeader || $reportContext) $record['verified_context']='EXCEL_REPORT_CONTEXT';
            }
            unset($record);
        }
        $text = $this->sourceMetadata($grid, $header);
        if($report=$this->repeatedMetadataColumns($grid[$header]['cells']))$text.=$this->repeatedMetadata($grid,$header,$report);
        if (in_array($format, ['xlsx','xls'], true)) {
            $text=preg_replace('/^\s*Nomor\s+Rekening\s*:/mi','Account:',$text);
            $text=preg_replace_callback('/(\bPeriode\s*:\s*)(\d{1,2})\/(\d{1,2})\/(\d{4})(\s*-\s*)(\d{1,2})\/(\d{1,2})\/(\d{4})/i',
                fn($m)=>$m[1].str_pad($m[2],2,'0',STR_PAD_LEFT).'/'.str_pad($m[3],2,'0',STR_PAD_LEFT).'/'.$m[4].$m[5].str_pad($m[6],2,'0',STR_PAD_LEFT).'/'.str_pad($m[7],2,'0',STR_PAD_LEFT).'/'.$m[8],$text);
        }

        foreach ($grid as $record) {
            if ($meta = app(CsvRecordKind::class)->equalsMetadata($record['cells'])) {
                $text .= "\n".$meta['label'].': '.$meta['value'];
            }
        }
        $dateFormat = match ($mapping['date_order'] ?? 'auto') {
            'dmy' => 'd/m/Y', 'mdy' => 'm/d/Y', 'ymd' => 'Y-m-d',
            'auto' => null, default => throw new DomainException('PARSER_DATE_AMBIGUOUS')
        };
        $originalHeaders = $grid[$header]['cells'];
        $transactions = [];
        foreach (array_slice($grid, $header + 1) as $row) {
            if (($row['verified_context']??null)==='EXCEL_REPORT_CONTEXT') continue;
            if (! array_filter($row['cells'], fn ($v) => trim($v) !== '')) {
                continue;
            }
            $first = trim($row['cells'][0] ?? '');
            if (app(CsvRecordKind::class)->isContext($row['cells'],$columns['date'])) {
                continue;
            }
            if (in_array($format, ['xlsx', 'xls'], true) && count($row['cells']) < count($originalHeaders)) {
                $row['cells'] = array_pad($row['cells'], count($originalHeaders), '');
            }
            if (count($row['cells']) !== count($originalHeaders) && ! $inventory) {
                throw new DomainException('PARSER_CSV_ROW_SHAPE');
            }
            $transactions[] = $row;
        }
        if (! $transactions) {
            throw new DomainException('PARSER_MAPPING_REQUIRED');
        }
        if ($this->verifiedTotalsFooter($transactions, $columns, $originalHeaders)) {
            $footer = array_pop($transactions);
            foreach ($grid as &$record) {
                if ($record['source_row'] === $footer['source_row']) {
                    $record['verified_context'] = 'RECONCILED_TOTALS_FOOTER';
                }
            }
            unset($record);
        }
        if (isset($columns['currency'])) {
            // Derive currency only from the original explicit column; conflicting values remain ambiguous.
            foreach (array_unique(array_map(fn ($r) => strtoupper(trim($r['cells'][$columns['currency']] ?? '')), $transactions)) as $currency) {
                if (preg_match('/^[A-Z]{3}$/D', $currency)) {
                    $text .= "\nCurrency: ".$currency;
                }
            }
        }
        // Some bank exports leave only the DB/CR header blank, between Amount and Balance.
        // Accept that precise layout only when every source value explicitly supplies the direction.
        if (isset($columns['amount'], $columns['balance']) && ! isset($columns['direction'])
            && ! isset($columns['debit'], $columns['credit'])) {
            $directionColumn = $columns['amount'] + 1;
            if ($columns['balance'] === $directionColumn + 1 && isset($originalHeaders[$directionColumn])
                && trim($originalHeaders[$directionColumn]) === ''
                && ! array_filter($transactions, fn ($r) => ! in_array(strtoupper(trim($r['cells'][$directionColumn] ?? '')), ['DB', 'CR', 'D', 'C', 'DEBIT', 'CREDIT', 'DEBET'], true))) {
                $columns['direction'] = $directionColumn;
            }
        }
        $period = $this->period($text, $dateFormat);
        // Excel's text marker is removed only from an otherwise complete date, never references or narratives.
        $rawDates = array_map(fn ($r) => preg_replace("/^'(?=(?:\\d{2}[\\/-]\\d{2}[\\/-]\\d{4}|\\d{4}-\\d{2}-\\d{2})$)/", '', trim($r['cells'][$columns['date']] ?? '')), $transactions);
        if (in_array($format, ['xlsx', 'xls'], true)) {
            $rawDates=array_map(fn($value)=>preg_replace_callback('/^(\d{1,2})\/(\d{1,2})\/(\d{4})(.*)$/D',fn($m)=>str_pad($m[1],2,'0',STR_PAD_LEFT).'/'.str_pad($m[2],2,'0',STR_PAD_LEFT).'/'.$m[3].$m[4],$value),$rawDates);
            $rawDates = array_map(fn ($value) => preg_match('/^[0-9]{1,6}(?:\.[0-9]+)?$/D', $value)
                ? CarbonImmutable::parse(app(StatementParser::class)->date($value, 'excel', $source['date1904']))->format($dateFormat ?? 'Y-m-d') : $value, $rawDates);
        }
        try {
            $dates = $this->dates($rawDates, $period, $dateFormat);
        } catch (DomainException $e) {
            if (! $inventory) {
                throw $e;
            }
            $dates = array_map(function ($value) use ($period, $dateFormat) {
                try {
                    return $this->dates([$value], $period, $dateFormat)[0];
                } catch (DomainException) {
                    return $value;
                }
            }, $rawDates);
        }
        $values = [];
        foreach ($transactions as $r) {
            foreach (isset($columns['amount']) && ! isset($columns['debit'],$columns['credit']) ? ['amount', 'balance'] : ['debit', 'credit', 'balance'] as $key) {
                $v = trim($r['cells'][$columns[$key]] ?? '');
                if ($key === 'amount') {
                    $v = preg_replace('/\s+(DB|CR|DEBIT|CREDIT)\s*$/i', '', $v);
                }if ($v !== '' && $v !== '-') {
                    $values[] = $v;
                }
            }
        }
        try {
            $locale = $this->locale($values);
        } catch (DomainException $e) {
            if (! $inventory) {
                throw $e;
            }
            // A malformed value cannot erase the other records. Ambiguous values remain errors.
            $usable = array_filter($values, function ($value) {
                try {
                    $this->locale([$value]);
                    return true;
                } catch (DomainException) {
                    return false;
                }
            });
            try {
                $locale = $usable ? $this->locale(array_values($usable)) : 'plain';
            } catch (DomainException) {
                $locale = 'plain';
            }
        }
        $canonical = ['date', 'reference', 'description', 'debit', 'credit', 'balance', 'transaction id'];
        if (isset($columns['currency'])) {
            $canonical[] = 'currency';
        }
        $adapted = [['source_row' => $grid[$header]['source_row'], 'cells' => $canonical, 'page' => 1]];
        foreach ($transactions as $n => $r) {
            try {
            if (count($r['cells']) !== count($originalHeaders)) {
                throw new DomainException('PARSER_CSV_ROW_SHAPE');
            }
            $cells = $r['cells'];
            $get = fn ($key) => isset($columns[$key]) ? trim($cells[$columns[$key]]) : '';
            $debit = $get('debit');
            $credit = $get('credit');
            if (! isset($columns['debit'],$columns['credit'])) {
                $amount = $get('amount');
                $direction = $get('direction');
                if (preg_match('/\s+(DB|CR|DEBIT|CREDIT)\s*$/i', $amount, $m)) {
                    if ($direction !== '' && $this->direction($direction) !== $this->direction($m[1])) {
                        throw new DomainException('PARSER_DIRECTION_AMBIGUOUS');
                    }
                    $direction = $m[1];
                    $amount = trim(substr($amount, 0, -strlen($m[0])));
                }
                $direction = $this->direction($direction);
                $amount = Decimal::of($amount, $locale, false);
                $debit = $direction === 'debit' ? $amount : '0';
                $credit = $direction === 'credit' ? $amount : '0';
            } else {
                $debit = $debit === '' || $debit === '-' ? '0' : Decimal::of($debit, $locale, false);
                $credit = $credit === '' || $credit === '-' ? '0' : Decimal::of($credit, $locale, false);
            }
            $adaptedCells = [$dates[$n], $get('reference'), $get('description'), $debit, $credit, Decimal::of($get('balance'), $locale), $get('native_id')];
            if (isset($columns['currency'])) {
                $adaptedCells[] = strtoupper($get('currency'));
            }
            $adapted[] = ['source_row' => $r['source_row'], 'cells' => $adaptedCells, 'page' => 1];
            } catch (DomainException $e) {
                if (! $inventory) {
                    throw $e;
                }
                $adapted[] = ['source_row' => $r['source_row'], 'cells' => [$dates[$n], '', '', '@invalid', '@invalid', '@invalid', ''], 'page' => 1, 'source_errors' => [$e->getMessage()]];
            }
        }
        $orderedDates = $inventory ? array_values(array_filter($dates, fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d))) : $dates;
        $asc = $orderedDates;
        $desc = $orderedDates;
        sort($asc);
        rsort($desc);
        if ($orderedDates !== $asc && $orderedDates !== $desc) {
            throw new DomainException('PARSER_ORDER_AMBIGUOUS');
        }
        $order = $orderedDates === $asc ? 'ascending' : 'descending';
        // Metadata conversion is grounded solely in explicit source labels, never account defaults.
        $text = preg_replace_callback('/^\s*(?:(?:(?:Tipe|Kode)\s+)?Mata Uang|Currency)\s*:\s*(Rp|[A-Z]{3})\s*$/mi', fn ($m) => 'Currency: '.(strcasecmp($m[1], 'Rp') === 0 ? 'IDR' : strtoupper($m[1])), $text);
        if ($period) {
            $text .= "\nPeriod Start: ".$period[0]."\nPeriod End: ".$period[1];
        }
        $source['text'] = $text;
        $source['grid'] = $adapted;

        return ['source' => $source, 'source_records' => $namedExcel['source_records'] ?? $grid, 'coverage_month'=>$namedExcel['coverage_month']??null, 'mapping' => array_merge($mapping, ['columns' => [], 'date_format' => 'Y-m-d', 'amount_locale' => 'plain', 'order' => $order]),
            'metadata_mapping' => ['date_format' => 'Y-m-d', 'amount_locale' => $locale],
            'detection' => ['mode' => 'auto', 'delimiter' => $delimiter, 'source_format' => $format, 'sheet' => in_array($format, ['xlsx', 'xls'], true) ? (int)($mapping['sheet'] ?? 1) : null, 'header_row' => $grid[$header]['source_row'], 'amount_locale' => $locale, 'order' => $order, 'date_order' => $mapping['date_order'] ?? 'auto', 'combined_amount' => ! isset($columns['debit'],$columns['credit']), 'year_from_source_period' => (bool) array_filter($transactions, fn ($r) => preg_match('/^\d{2}\/\d{2}$/D', trim($r['cells'][$columns['date']]))), 'fields' => array_keys($columns)], 'source_headers' => $namedExcel['source_headers'] ?? $originalHeaders];
    }

    private function direction(string $value): string
    {
        return match (strtoupper(trim($value))) {
            'DB','D','DEBIT','DEBET' => 'debit','CR','C','CREDIT','KREDIT' => 'credit',default => throw new DomainException('PARSER_DIRECTION_AMBIGUOUS')
        };
    }

    /** Strict named report schema: Posting Date is the bank ledger date; Date/Value Date stay source evidence. */
    private function repeatedMetadataColumns(array $headers): ?array
    {
        $names=array_map(fn($s)=>$this->name($s),$headers);
        $required=['account'=>'account number','currency'=>'currency','opening'=>'opening balance','closing'=>'closing balance',
            'posting_date'=>'posting date','date'=>'date','value_date'=>'value date','debit'=>'debit','credit'=>'credit','balance'=>'balance'];
        $map=[];
        foreach($required as $key=>$name){$hits=array_keys($names,$name,true);if(count($hits)!==1)return null;$map[$key]=$hits[0];}
        foreach(['start'=>['start period','period start'],'end'=>['end period','period end']] as $key=>$aliases){
            $hits=array_keys(array_filter($names,fn($name)=>in_array($name,$aliases,true)));if(count($hits)!==1)return null;$map[$key]=$hits[0];
        }
        return $map;
    }

    private function repeatedMetadata(array $grid,int $header,array $columns): string
    {
        $metadata=[];
        foreach(['account','currency','start','end','opening','closing'] as $field){
            $values=[];
            foreach(array_slice($grid,$header+1) as $row){
                if(!array_filter($row['cells'],fn($v)=>trim($v)!==''))continue;
                $values[]=trim($row['cells'][$columns[$field]]??'');
            }
            $values=array_values(array_unique($values));
            if(count($values)!==1||$values[0]==='')throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
            $metadata[$field]=$values[0];
        }
        foreach(['start','end'] as $field)$metadata[$field]=$this->dates([$metadata[$field]],null)[0];
        return "\nAccount: ".$metadata['account']."\nCurrency: ".$metadata['currency']."\nPeriod Start: ".$metadata['start']."\nPeriod End: ".$metadata['end']
            ."\nOpening Balance: ".$metadata['opening']."\nClosing Balance: ".$metadata['closing'];
    }

    private function sourceMetadata(array $grid, int $header): string
    {
        $lines = [];
        foreach ($grid as $index => $record) {
            $line = implode(' ', $record['cells']);
            if ($index < $header) {
                if (preg_match('/^\s*#?\s*Account\s*:\s*([A-Z0-9][A-Z0-9-]*)\s*\/\s*.+\(\s*([A-Z]{3})\s*\)\s*$/iD', $line, $m)) {
                    $line = 'Account: '.strtoupper($m[1])."\nCurrency: ".strtoupper($m[2]);
                } elseif (preg_match('/^\s*#?\s*(Starting|Opening|Ending|Closing)\s+Balance\s*:\s*(?:([A-Z]{3}|Rp)\s+)?(-?\d[\d.,]*)\s*$/iD', $line, $m)) {
                    $line = (in_array(strtolower($m[1]), ['starting', 'opening'], true) ? 'Opening' : 'Closing').' Balance: '.$m[3];
                    if ($m[2] !== '') {
                        $line .= "\nCurrency: ".(strcasecmp($m[2], 'Rp') === 0 ? 'IDR' : strtoupper($m[2]));
                    }
                } else {
                    $line = preg_replace('/^(\s*#?\s*)Period\s*:/i', '$1Periode:', $line);
                }
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    private function verifiedTotalsFooter(array $rows, array $columns, array $headers): bool
    {
        if (count($rows) < 2 || ! isset($columns['date'], $columns['currency'], $columns['debit'], $columns['credit'], $columns['balance'])
            || $this->name($headers[0] ?? '') !== 'no' || $this->name($headers[$columns['date']]) !== 'posting date') {
            return false;
        }
        $footer = array_pop($rows);
        $moneyColumns = [$columns['debit'], $columns['credit'], $columns['balance']];
        foreach ($footer['cells'] as $index => $value) {
            if (! in_array($index, $moneyColumns, true) && trim($value) !== '') {
                return false;
            }
        }
        try {
            $values = [];
            foreach (array_merge($rows, [$footer]) as $row) {
                foreach ($moneyColumns as $index) {
                    $values[] = trim($row['cells'][$index] ?? '');
                }
            }
            $locale = $this->locale(array_values(array_filter($values, fn ($v) => $v !== '' && $v !== '-')));
            $debit = $credit = '0.0000';
            foreach ($rows as $row) {
                $debit = Decimal::add($debit, Decimal::of(trim($row['cells'][$columns['debit']] ?? '') ?: '0', $locale, false));
                $credit = Decimal::add($credit, Decimal::of(trim($row['cells'][$columns['credit']] ?? '') ?: '0', $locale, false));
            }
            $last = end($rows);

            return Decimal::cmp($debit, Decimal::of($footer['cells'][$columns['debit']] ?? '', $locale, false)) === 0
                && Decimal::cmp($credit, Decimal::of($footer['cells'][$columns['credit']] ?? '', $locale, false)) === 0
                && Decimal::cmp(Decimal::of($last['cells'][$columns['balance']] ?? '', $locale), Decimal::of($footer['cells'][$columns['balance']] ?? '', $locale)) === 0;
        } catch (DomainException) {
            return false;
        }
    }

    private function locale(array $values): string
    {
        $valid = [];
        foreach (['plain', 'id', 'international'] as $locale) {
            try {
                $normalized = array_map(fn ($v) => Decimal::of($v, $locale), $values);
                $valid[$locale] = $normalized;
            } catch (DomainException) {
            }
        }
        if (! $valid || count(array_unique(array_map(fn ($v) => json_encode($v), $valid))) !== 1) {
            throw new DomainException('PARSER_NUMBER_AMBIGUOUS');
        }

        return array_key_first($valid);
    }

    private function period(string $text, ?string $dateFormat = null): ?array
    {
        preg_match_all('/^\s*(?:#\s*)?Periode\s*:\s*(\d{2}\/\d{2}\/\d{4})\s*-\s*(\d{2}\/\d{2}\/\d{4})\s*$/mi', $text, $matches, PREG_SET_ORDER);
        if (! $matches) {
            if (preg_match('/^\s*#?\s*Period Start\s*:\s*(\d{4}-\d{2}-\d{2})\s*$/mi', $text, $a) && preg_match('/^\s*#?\s*Period End\s*:\s*(\d{4}-\d{2}-\d{2})\s*$/mi', $text, $b)) {
                $start = $this->date($a[1], 'Y-m-d');
                $end = $this->date($b[1], 'Y-m-d');
                if (! $this->validPeriod($start, $end)) {
                    throw new DomainException('PARSER_DATE_AMBIGUOUS');
                }

                return [$start, $end];
            }

            return null;
        }
        $ranges = [];
        foreach ($matches as $m) {
            $possible = [];
            foreach ($dateFormat ? [$dateFormat] : ['d/m/Y', 'm/d/Y'] as $format) {
                try {
                    $a = $this->date($m[1], $format);
                    $b = $this->date($m[2], $format);
                    if ($this->validPeriod($a, $b)) {
                        $possible[json_encode([$a, $b])] = [$a, $b];
                    }
                } catch (DomainException) {
                }
            }
            if (count($possible) !== 1) {
                throw new DomainException('PARSER_DATE_AMBIGUOUS');
            }
            $ranges[] = array_values($possible)[0];
        }
        if (count(array_unique(array_map('json_encode', $ranges))) !== 1) {
            throw new DomainException('PARSER_DATE_AMBIGUOUS');
        }

        return $ranges[0];
    }

    private function validPeriod(string $start, string $end): bool
    {
        $utc = new \DateTimeZone('UTC');
        $first = new \DateTimeImmutable($start, $utc);
        $last = new \DateTimeImmutable($end, $utc);

        return $first <= $last && $last <= $first->add(new \DateInterval('P366D'));
    }

    private function date(string $s, string $format): string
    {
        foreach ([$format, $format.' H:i:s'] as $sourceFormat) {
            try {
                $d = CarbonImmutable::createFromFormat('!'.$sourceFormat, $s, 'UTC');
                if ($d && $d->format($sourceFormat) === $s) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }
        throw new DomainException('PARSER_DATE_AMBIGUOUS');
    }

    private function dates(array $values, ?array $period, ?string $dateFormat = null): array
    {
        $valid = [];
        foreach ($dateFormat ? [$dateFormat] : ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y', 'd M Y', 'j M Y'] as $format) {
            try {
                $dates = array_map(fn ($s) => $this->date($s, $format), $values);
                if ($period && array_filter($dates, fn ($d) => $d < $period[0] || $d > $period[1])) {
                    continue;
                }
                $valid[] = $dates;
            } catch (DomainException) {
            }
        }
        if (! $valid && $period) {
            $dates = [];
            foreach ($values as $s) {
                if (! preg_match('/^\d{2}\/\d{2}$/D', $s)) {
                    throw new DomainException('PARSER_DATE_AMBIGUOUS');
                }
                $possibilities = [];
                for ($year = (int) substr($period[0], 0, 4); $year <= (int) substr($period[1], 0, 4); $year++) {
                    foreach ($dateFormat ? [$dateFormat] : ['d/m/Y', 'm/d/Y'] as $format) {
                        try {
                            $date = $this->date($s.'/'.$year, $format);
                            if ($date >= $period[0] && $date <= $period[1]) {
                                $possibilities[] = $date;
                            }
                        } catch (DomainException) {
                        }
                    }
                }
                $possibilities = array_values(array_unique($possibilities));
                if (count($possibilities) !== 1) {
                    throw new DomainException('PARSER_DATE_AMBIGUOUS');
                }$dates[] = $possibilities[0];
            }
            $valid[] = $dates;
        }
        if (count(array_unique(array_map('json_encode', $valid))) !== 1) {
            throw new DomainException('PARSER_DATE_AMBIGUOUS');
        }

        return $valid[0];
    }
}
