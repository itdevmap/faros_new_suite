<?php

namespace App\Services\Parsing;

use DomainException;
use SimpleXMLElement;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use ZipArchive;

class SourceExtractor
{
    public function extract(#[\SensitiveParameter] string $path, string $format, array $mapping, callable $progress): array
    {
        $result = match ($format) {
            'xls' => app(LegacyExcelReader::class)->extract($path, $mapping, $progress), 'csv' => $this->csv($path, $mapping, $progress),'xlsx' => $this->xlsx($path, $mapping, $progress),'pdf' => $this->pdf($path, $mapping, $progress),default => throw new DomainException('PARSER_FORMAT_UNSUPPORTED')
        };
        if (strlen($result['text']) > config('parsing.max_text_bytes')) {
            throw new DomainException('PARSER_TEXT_LIMIT');
        }

        return $result;
    }

    private function csv(string $path, array $map, callable $progress): array
    {
        $delimiter = match ($map['delimiter'] ?? 'comma') {
            'comma' => ',','semicolon' => ';','tab' => "\t",default => throw new DomainException('PARSER_DELIMITER_INVALID')
        };
        $handle = fopen($path, 'rb');
        $rawHandle = fopen($path, 'rb');
        // A UTF-8 BOM precedes CSV syntax; consume it before fgetcsv interprets quoted fields.
        if (fread($handle, 3)!=="\xEF\xBB\xBF") rewind($handle);
        $grid = [];
        $text = [];
        $n = 0;
        $physicalLine = 1;
        $previousOffset = 0;
        try {
            while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $n++;
                if ($n > config('parsing.max_rows') + 100) {
                    throw new DomainException('PARSER_ROW_LIMIT');
                }$row = array_map(fn ($v) => (string) $v, $row);
                if ($n === 1 && isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                }if (count($row) > 201) {
                    throw new DomainException('PARSER_COLUMN_LIMIT');
                }
                $endOffset = ftell($handle);
                $raw = fread($rawHandle, $endOffset - $previousOffset);
                $breaks = preg_match_all('/\r\n|\n|\r/', $raw);
                $lineEnd = $physicalLine + max(0, $breaks - (preg_match('/(?:\r\n|\n|\r)$/D', $raw) ? 1 : 0));
                $grid[] = ['source_row' => $n, 'cells' => $row, 'page' => 1, 'line_start' => $physicalLine, 'line_end' => $lineEnd];
                $physicalLine += $breaks;
                $previousOffset = $endOffset;
                $text[] = implode(' ', $row);
            }
        } finally {
            fclose($handle);
            fclose($rawHandle);
        }
        $progress(1, 1);

        return ['grid' => $grid, 'text' => implode("\n", $text), 'pages' => 1, 'engine' => 'csv', 'date1904' => false, 'confidence' => null];
    }

    private function xml(#[\SensitiveParameter] string|false $xml): SimpleXMLElement
    {
        if (! is_string($xml) || strlen($xml) > 12 * 1024 * 1024 || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new DomainException('PARSER_XLSX_INVALID');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            if (! $doc) {
                throw new DomainException('PARSER_XLSX_INVALID');
            }

return $doc;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function xlsx(string $path, array $map, callable $progress): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new DomainException('PARSER_XLSX_INVALID');
        }
        try {
            $workbook = $this->xml($zip->getFromName('xl/workbook.xml'));
            $sheets = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]');
            $index = (int) ($map['sheet'] ?? 1) - 1;
            if ($index < 0 || $index >= count($sheets)) {
                throw new DomainException('PARSER_WORKSHEET_INVALID');
            }
            $id = (string) $sheets[$index]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $rels = $this->xml($zip->getFromName('xl/_rels/workbook.xml.rels'));
            $target = null;
            foreach ($rels->xpath('//*[local-name()="Relationship"]') as $rel) {
                if ((string) $rel['Id'] === $id) {
                    $target = (string) $rel['Target'];
                }
            }
            if (! $target || str_contains($target, '..') || str_contains($target, '\\')) {
                throw new DomainException('PARSER_WORKSHEET_INVALID');
            }
            $target = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            if (! preg_match('~^xl/worksheets/[A-Za-z0-9_-]+\.xml$~D', $target)) {
                throw new DomainException('PARSER_WORKSHEET_INVALID');
            }
            $shared = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXml !== false) {
                foreach ($this->xml($sharedXml)->xpath('//*[local-name()="si"]') as $item) {
                    $value = '';
                    foreach ($item->xpath('./*[local-name()="t"]|./*[local-name()="r"]/*[local-name()="t"]') as $part) {
                        $value .= (string) $part;
                    }$shared[] = $value;
                }
            }
            $grid = $text = [];
            $sheetXml = $zip->getFromName($target);
            if (! is_string($sheetXml) || preg_match_all('/<(?:[A-Za-z0-9_]+:)?row\b/', $sheetXml) > config('parsing.max_rows') + 100) {
                throw new DomainException('PARSER_ROW_LIMIT');
            }$worksheet = $this->xml($sheetXml);
            foreach ($worksheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
                $n = (int) $row['r'];
                if ($n < 1 || count($grid) > config('parsing.max_rows') + 100) {
                    throw new DomainException('PARSER_ROW_LIMIT');
                }$cells = [];
                foreach ($row->xpath('./*[local-name()="c"]') as $cell) {
                    if ($cell->xpath('./*[local-name()="f"]')) {
                        throw new DomainException('PARSER_FORMULA_NOT_SUPPORTED');
                    }
                    $coordinate = (string) $cell['r'];
                    if (! preg_match('/^([A-Z]{1,3})[1-9][0-9]*$/D', $coordinate, $m)) {
                        throw new DomainException('PARSER_XLSX_INVALID');
                    }
                    $column = 0;
                    foreach (str_split($m[1]) as $char) {
                        $column = $column * 26 + ord($char) - 64;
                    }$column--;
                    if ($column > 200) {
                        throw new DomainException('PARSER_COLUMN_LIMIT');
                    }
                    $type = (string) $cell['t'];
                    $values = $cell->xpath('./*[local-name()="v"]');
                    $v = $values ? (string) $values[0] : '';
                    if ($type === 's') {
                        if (! ctype_digit($v)) {
                            throw new DomainException('PARSER_XLSX_INVALID');
                        }$v = $shared[(int) $v] ?? throw new DomainException('PARSER_XLSX_INVALID');
                    } elseif ($type === 'inlineStr') {
                        $v = '';
                        foreach ($cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') as $t) {
                            $v .= (string) $t;
                        }
                    } elseif (in_array($type, ['e', 'b'], true)) {
                        throw new DomainException('PARSER_CELL_TYPE_UNSUPPORTED');
                    }
                    $cells[$column] = $v;
                }
                $dense = [];
                if ($cells) {
                    for ($i = 0; $i <= max(array_keys($cells)); $i++) {
                        $dense[] = $cells[$i] ?? '';
                    }
                }
                $grid[] = ['source_row' => $n, 'cells' => $dense, 'page' => 1];
                $text[] = implode(' ', $dense);
            }
            $props = $workbook->xpath('//*[local-name()="workbookPr"]');
            $date1904 = $props && in_array((string) $props[0]['date1904'], ['1', 'true'], true);
            $progress(1, 1);

            return ['grid' => $grid, 'text' => implode("\n", $text), 'pages' => 1, 'engine' => 'xlsx', 'date1904' => $date1904, 'confidence' => null];
        } finally {
            $zip->close();
        }
    }

    private function pdf(string $path, array $map, callable $progress): array
    {
        try {
            $config = new Config;
            $config->setDecodeMemoryLimit(32 * 1024 * 1024);
            $parser = new Parser([], $config);
            $pdf = $parser->parseFile($path);
            $pages = $pdf->getPages();
        } catch (\Throwable) {
            throw new DomainException('PARSER_PDF_INVALID');
        }
        $count = count($pages);
        if (! $count || $count > config('parsing.max_pages')) {
            throw new DomainException('PARSER_PAGE_LIMIT');
        }
        $texts = [];
        $needsOcr = ($map['pdf_mode'] ?? 'auto') === 'ocr';
        foreach ($pages as $i => $page) {
            $text = trim($page->getText());
            $texts[$i + 1] = $text;
            if (mb_strlen($text) < 20) {
                $needsOcr = true;
            }
        }
        $engine = 'pdf_text';
        if ($needsOcr) {
            $ocr = app(NativeOcr::class)->extract($path, $progress);
            if ($ocr['page_count'] !== $count) {
                throw new DomainException('PARSER_OCR_INCOMPLETE');
            }foreach ($ocr['pages'] as $page) {
                if (($map['pdf_mode'] ?? 'auto') === 'ocr' || mb_strlen($texts[$page['page']] ?? '') < 20) {
                    $texts[$page['page']] = $page['text'];
                }
            }$engine = 'windows_ocr';
        }
        ksort($texts);
        $lines = [];
        $all = [];
        foreach ($texts as $number => $text) {
            if (trim($text) === '') {
                throw new DomainException('PARSER_OCR_INCOMPLETE');
            }foreach (preg_split('/\R/u', $text) as $line) {
                $lines[] = ['source_row' => count($lines) + 1, 'line' => trim($line), 'page' => $number];
            }$all[] = $text;
        }
        $text = implode("\n", $all);
        if (strlen($text) > config('parsing.max_text_bytes')) {
            throw new DomainException('PARSER_TEXT_LIMIT');
        }$progress($count,$count);

        return ['lines' => $lines, 'text' => $text, 'pages' => $count, 'engine' => $engine, 'date1904' => false, 'confidence' => null];
    }
}
