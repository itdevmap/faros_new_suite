<?php

namespace App\Services\Parsing;

use App\Support\Decimal;
use Carbon\CarbonImmutable;
use DomainException;

class StatementParser
{
    private const ALIASES = ['date' => ['date', 'txn date', 'tanggal', 'transaction date'], 'reference' => ['reference', 'ref', 'referensi', 'no ref'], 'description' => ['description', 'narration', 'keterangan', 'deskripsi'], 'debit' => ['debit', 'debet', 'withdrawal'], 'credit' => ['credit', 'kredit', 'deposit'], 'balance' => ['balance', 'saldo'], 'native_id' => ['transaction id', 'bank transaction id', 'id transaksi'], 'currency' => ['currency', 'crrency', 'ccy', 'mata uang']];

    public function parse(#[\SensitiveParameter] string $path, string $format, array $mapping, callable $progress): array
    {
        $auto = null;
        if (in_array($format, ['csv', 'xlsx', 'xls'], true) && ($mapping['mode'] ?? ($mapping === [] ? 'auto' : 'manual')) === 'auto') {
            $auto = app(CsvAutoMapper::class)->resolve($path, $mapping, $progress, $format);
            $source = $auto['source'];
            $mapping = $auto['mapping'];
        } else {
            $source = app(SourceExtractor::class)->extract($path, $format, $mapping, $progress);
        }
        $locale = $mapping['amount_locale'] ?? 'plain';
        $metadata = $this->metadata($source['text'], $auto['metadata_mapping'] ?? $mapping);
        $rows = [];
        $unparsed = [];
        $headers = [];
        if (isset($source['grid'])) {
            $headerIndex = null;
            $columns = [];
            foreach ($source['grid'] as $i => $line) {
                $names = array_map(fn ($v) => mb_strtolower(trim($v)), $line['cells']);
                foreach (self::ALIASES as $field => $aliases) {
                    $requested = $mapping['columns'][$field] ?? null;
                    $matches = [];
                    foreach ($names as $position => $name) {
                        if ($requested !== null ? $name === mb_strtolower(trim($requested)) : in_array($name, $aliases, true)) {
                            $matches[] = $position;
                        }
                    }if (count($matches) === 1) {
                        $columns[$field] = $matches[0];
                    } elseif (count($matches) > 1) {
                        throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
                    }
                }
                if (isset($columns['date'],$columns['debit'],$columns['credit'],$columns['balance'])) {
                    $headerIndex = $i;
                    $headers = $line['cells'];
                    break;
                }$columns = [];
            }
            if ($headerIndex === null) {
                throw new DomainException('PARSER_MAPPING_REQUIRED');
            }
            $dataLines = array_values(array_filter(array_slice($source['grid'], $headerIndex + 1), fn ($line) => array_filter($line['cells'], fn ($v) => trim($v) !== '') && ! app(CsvRecordKind::class)->isContext($line['cells'],$columns['date'])));
            $rowTotal = count($dataLines);
            foreach ($dataLines as $line) {
                if (! array_filter($line['cells'], fn ($v) => trim($v) !== '')) {
                    continue;
                }
                $raw = [];
                foreach (self::ALIASES as $field => $aliases) {
                    $raw[$field] = isset($columns[$field]) ? ($line['cells'][$columns[$field]] ?? '') : '';
                }
                $raw['currency_present'] = isset($columns['currency']);
                $rows[] = $this->normalize($raw, $line['source_row'], $line['page'], $mapping, $source['date1904']);
                if (! empty($line['source_errors'])) {
                    $last = array_key_last($rows);
                    $rows[$last]['errors'] = array_values(array_unique(array_merge($rows[$last]['errors'], $line['source_errors'])));
                }
                if (count($rows) % 25 === 0 || count($rows) === $rowTotal) {
                    $progress($source['pages'], $source['pages'], ['done' => count($rows), 'total' => $rowTotal]);
                }
            }
        } else {
            $amount = '(?:-?(?:Rp|IDR|USD|EUR|SGD|AUD|JPY|CNY)?\s*\d[\d.,]*|-)';
            foreach ($source['lines'] as $line) {
                $text = $line['line'];
                if ($text === '' || $this->knownNonTransaction($text)) {
                    continue;
                }
                if (preg_match('~^(?<date>\d{4}-\d{2}-\d{2}|\d{2}/\d{2}/\d{4})\s+(?<reference>\S+)\s+(?<description>.*?)\s+(?<debit>'.$amount.')\s+(?<credit>'.$amount.')\s+(?<balance>'.$amount.')$~uD', $text, $m)) {
                    $rows[] = $this->normalize($m + ['native_id' => ''], $line['source_row'], $line['page'], $mapping, false);
                } else {
                    $unparsed[] = ['source_row' => $line['source_row'], 'page' => $line['page']];
                }
            }
        }
        if (($mapping['order'] ?? 'ascending') === 'descending') {
            $rows = array_reverse($rows);
        }
        if (count($rows) > config('parsing.max_rows')) {
            throw new DomainException('PARSER_ROW_LIMIT');
        }

        $result = ['text' => $source['text'], 'rows' => $rows, 'metadata' => $metadata, 'pages' => $source['pages'], 'engine' => $source['engine'], 'confidence' => null, 'headers' => $headers, 'unparsed' => $unparsed, 'auto_mapping' => $auto['detection'] ?? null, 'source_headers' => $auto['source_headers'] ?? $headers];
        if (($mapping['inventory_errors'] ?? false) && isset($source['grid'])) {
            $result['source_records'] = $auto['source_records'] ?? $source['grid'] ?? [];
            $result['header_row'] = $auto['detection']['header_row'] ?? (isset($headerIndex) ? $source['grid'][$headerIndex]['source_row'] : null);
        }
        if (!empty($auto['coverage_month'])) $result['coverage_month']=$auto['coverage_month'];
        return app(DerivedStatementBalances::class)->apply($result);
    }

    private function normalize(#[\SensitiveParameter] array $raw, int $index, int $page, array $mapping, bool $date1904): array
    {
        $errors = [];
        $currencies = [];
        if ($raw['currency_present'] ?? false) {
            $currency = strtoupper(trim($raw['currency'] ?? ''));
            if (preg_match('/^[A-Z]{3}$/D', $currency)) {
                $currencies[] = $currency;
            } else {
                $errors[] = 'invalid_currency';
            }
        }
        foreach (['debit', 'credit', 'balance'] as $field) {
            if (preg_match('/\b(IDR|USD|EUR|SGD|AUD|JPY|CNY|Rp)\s*/i', (string) ($raw[$field] ?? ''), $unit)) {
                $currencies[] = strtoupper($unit[1]) === 'RP' ? 'IDR' : strtoupper($unit[1]);
            }
        }$row = ['source_row' => $index, 'page' => $page, 'date' => null, 'reference' => mb_substr(trim($raw['reference'] ?? ''), 0, 255), 'description' => mb_substr(trim($raw['description'] ?? ''), 0, 1000), 'native_id' => mb_substr(trim($raw['native_id'] ?? ''), 0, 128), 'debit' => null, 'credit' => null, 'balance' => null, 'confidence' => null, 'source_currencies' => array_values(array_unique($currencies))];
        try {
            $row['date'] = $this->date($raw['date'] ?? '', $mapping['date_format'] ?? 'Y-m-d', $date1904);
        } catch (DomainException) {
            $errors[] = 'invalid_date';
        }
        foreach (['debit', 'credit', 'balance'] as $field) {
            try {
                $value = trim((string) ($raw[$field] ?? ''));
                if ($value === '' || $value === '-') {
                    if ($field === 'balance') {
                        throw new DomainException('missing_balance');
                    }$value = '0';
                }$row[$field] = Decimal::of($value, $mapping['amount_locale'] ?? 'plain', $field === 'balance');
            } catch (DomainException) {
                $errors[] = 'invalid_'.$field;
            }
        }
        $row['errors'] = $errors;

        return $row;
    }

    public function date(string $value, string $format, bool $date1904 = false): string
    {
        $value = trim($value);
        if ($format === 'excel') {
            if (! preg_match('/^[0-9]{1,6}(?:\.[0-9]+)?$/D', $value)) {
                throw new DomainException('PARSER_DATE_INVALID');
            }$days = (int) explode('.', $value)[0];
            if ($days < 61 || $days > 100000) {
                throw new DomainException('PARSER_DATE_INVALID');
            }

            return CarbonImmutable::parse($date1904 ? '1904-01-01' : '1899-12-30', 'UTC')->addDays($days)->toDateString();
        }
        if (! in_array($format, ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y'], true)) {
            throw new DomainException('PARSER_DATE_INVALID');
        }
        try {
            $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'UTC');
            if (! $date || $date->format($format) !== $value) {
                throw new DomainException('PARSER_DATE_INVALID');
            }

            return $date->toDateString();
        } catch (\Throwable) {
            throw new DomainException('PARSER_DATE_INVALID');
        }
    }

    private function knownNonTransaction(string $text): bool
    {
        return (bool) preg_match('/^(?:#|FAROS\s+SYNTHETIC|TEST ONLY|BANK STATEMENT|REKENING KORAN|Account\s*:|No\.?\s*Rekening\s*:|Currency\s*:|Mata Uang\s*:|Period Start\s*:|Period End\s*:|Periode Awal\s*:|Periode Akhir\s*:|Opening Balance\s*:|Closing Balance\s*:|Saldo Awal\s*:|Saldo Akhir\s*:|Date\s+Reference|Tanggal\s+|Page\s+\d+\s+(?:of|\/)\s*\d+|Halaman\s+\d+|No Transactions\s*:)/i', $text);
    }

    private function metadata(#[\SensitiveParameter] string $text, array $mapping): array
    {
        $out = ['account' => null, 'currency' => null, 'period_start' => null, 'period_end' => null, 'opening' => null, 'closing' => null, 'ambiguous' => false, 'synthetic' => (bool) preg_match('/SYNTHETIC|BUKAN DOKUMEN BANK ASLI|TEST ONLY/i', $text), 'no_transactions' => false];
        $patterns = ['account' => '(?:Account|No\.?\s*Rekening)', 'currency' => '(?:Currency|Mata Uang)', 'period_start' => '(?:Period Start|Periode Awal)', 'period_end' => '(?:Period End|Periode Akhir)', 'opening' => '(?:Opening Balance|Saldo Awal)', 'closing' => '(?:Closing Balance|Saldo Akhir)'];
        foreach ($patterns as $key => $label) {
            preg_match_all('/^\s*#?\s*'.$label.'\s*:\s*([^\r\n]+)\s*$/mi', $text, $matches);
            $values = array_values(array_unique(array_map('trim', $matches[1] ?? [])));
            if (count($values) > 1) {
                $out['ambiguous'] = true;

                continue;
            }if (! $values) {
                continue;
            }$value = $values[0];
            try {
                $out[$key] = match ($key) {
                    'account' => strtoupper(preg_replace('/[\s-]/', '', $value)),'currency' => preg_match('/^[A-Z]{3}$/D', strtoupper($value)) ? strtoupper($value) : null,'period_start','period_end' => $this->date($value, preg_match('/^\d{4}-/', $value) ? 'Y-m-d' : ($mapping['date_format'] ?? 'Y-m-d')),'opening','closing' => Decimal::of($value, $mapping['amount_locale'] ?? 'plain')
                };
            } catch (DomainException) {
                $out[$key] = null;
            }
        }
        $out['no_transactions'] = (bool) preg_match('/^\s*#?\s*No Transactions\s*:\s*(?:true|yes)\s*$/mi', $text);

        return $out;
    }
}
