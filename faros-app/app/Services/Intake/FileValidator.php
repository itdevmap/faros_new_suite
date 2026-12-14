<?php

namespace App\Services\Intake;

use DomainException;
use ZipArchive;

class FileValidator
{
    public function inspect(string $path, string $filename): string
    {
        $size = filesize($path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (! $size || $size > config('intake.max_bytes') || ! in_array($extension, ['csv', 'pdf', 'xlsx', 'xls'], true)) {
            throw new DomainException('INTAKE_TYPE_OR_SIZE');
        }
        $bytes = file_get_contents($path);
        if ($extension === 'csv') {
            if (! mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0") || ! preg_match('/[,;\t]/', $bytes) || count(explode("\n", $bytes)) > 100001) {
                throw new DomainException('INTAKE_CSV_INVALID');
            }
        } elseif ($extension === 'pdf') {
            if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -2048), '%%EOF') || preg_match('~/(JavaScript|JS|Launch|EmbeddedFile|Encrypt|OpenAction)\b~i', $bytes)) {
                throw new DomainException('INTAKE_PDF_UNSAFE_OR_INVALID');
            }
        } elseif ($extension === 'xls') {
            app(\App\Services\Parsing\LegacyExcelReader::class)->inspect($path);
        } else {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new DomainException('INTAKE_XLSX_INVALID');
            }
            try {
                if ($zip->numFiles > 2000 || $zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                    throw new DomainException('INTAKE_XLSX_INVALID');
                }
                $total = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $s = $zip->statIndex($i);
                    $name = $s['name'];
                    $total += $s['size'];
                    if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('~(vbaProject|externalLinks|embeddings|activeX|connections\.xml)~i', $name) || $s['size'] > config('intake.max_expanded_bytes') || $total > config('intake.max_expanded_bytes') || $s['size'] > max(1, $s['comp_size']) * 100) {
                        throw new DomainException('INTAKE_XLSX_UNSAFE');
                    }
                    if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                        $xml = $zip->getFromIndex($i);
                        if (! is_string($xml) || preg_match('~<!DOCTYPE|<!ENTITY|TargetMode\s*=\s*[\'\"]External|macroEnabled~i', $xml)) {
                            throw new DomainException('INTAKE_XLSX_UNSAFE');
                        }
                    }
                }
            } finally {
                $zip->close();
            }
        }

        return $extension;
    }
}
