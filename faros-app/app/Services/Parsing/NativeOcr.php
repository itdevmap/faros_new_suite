<?php

namespace App\Services\Parsing;

use DomainException;
use Symfony\Component\Process\Process;

class NativeOcr
{
    public function extract(#[\SensitiveParameter] string $path, callable $progress): array
    {
        if (PHP_OS_FAMILY !== 'Windows' || ! is_file(config('parsing.powershell') ?? '') || ! is_file(config('parsing.ocr_script'))) {
            throw new DomainException('PARSER_OCR_NOT_AVAILABLE');
        }
        $dir = storage_path('app/private/ocr-temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $out = tempnam($dir, 'result-');
        $state = tempnam($dir, 'progress-');
        try {
            $p = new Process([config('parsing.powershell'), '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', config('parsing.ocr_script'), '-InputPath', $path, '-OutputPath', $out, '-ProgressPath', $state, '-InputFormat', 'pdf', '-Language', config('parsing.ocr_language'), '-MaxPages', (string) config('parsing.max_pages')], null, NativeEnvironment::windows());
            $p->setTimeout(540);
            $p->start();
            $last = -1;
            while ($p->isRunning()) {
                $p->checkTimeout();
                $s = json_decode(file_get_contents($state) ?: '{}', true);
                if (is_array($s) && isset($s['pages_done'],$s['pages_total']) && $s['pages_done'] !== $last) {
                    $last = $s['pages_done'];
                    $progress((int) $s['pages_done'], (int) $s['pages_total']);
                }
                usleep(100000);
            }
            if (! $p->isSuccessful() || filesize($out) > 20 * 1024 * 1024) {
                throw new DomainException('PARSER_OCR_FAILED');
            }
            $result = json_decode(file_get_contents($out), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($result) || empty($result['pages']) || count($result['pages']) !== ($result['page_count'] ?? 0) || $result['page_count'] > config('parsing.max_pages')) {
                throw new DomainException('PARSER_OCR_INCOMPLETE');
            }
            foreach ($result['pages'] as &$page) {
                $page['text'] = $this->geometricText($page['lines'] ?? []);
            }
            unset($page);
            $progress($result['page_count'], $result['page_count']);

            return $result;
        } catch (DomainException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new DomainException('PARSER_OCR_FAILED');
        } finally {
            foreach ([$out, $state] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function geometricText(#[\SensitiveParameter] array $lines): string
    {
        $words = [];
        foreach ($lines as $line) {
            foreach ($line['words'] ?? [] as $word) {
                $words[] = $word;
            }
        }
        if (count($words) > 100000) {
            throw new DomainException('PARSER_OCR_LIMIT');
        }
        usort($words, fn ($a, $b) => ($a['y'] + $a['height'] / 2) <=> ($b['y'] + $b['height'] / 2));
        $rows = [];
        foreach ($words as $word) {
            $center = $word['y'] + $word['height'] / 2;
            $last = count($rows) - 1;
            if ($last < 0 || abs($center - $rows[$last]['center']) > max(6, $word['height'] * .55)) {
                $rows[] = ['center' => $center, 'words' => [$word]];
            } else {
                $rows[$last]['words'][] = $word;
            }
        }
        $text = [];
        foreach ($rows as $row) {
            usort($row['words'], fn ($a, $b) => $a['x'] <=> $b['x']);
            $text[] = implode(' ', array_column($row['words'], 'text'));
        }

        return implode("\n",$text);
    }
}
