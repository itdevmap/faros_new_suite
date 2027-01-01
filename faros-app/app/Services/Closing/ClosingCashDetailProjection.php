<?php

namespace App\Services\Closing;

use App\Models\{Company, SapDataSource};
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt};

/** Disposable encrypted movement rows, prepared with the authenticated report.
 * Caller must freshly authorize and compute the complete source version before
 * every read. Nothing in this cache is independent SAP/Finance evidence.
 */
class ClosingCashDetailProjection
{
    private const TTL = 14400;

    public function build(array $data, array $report, array $input, string $version): ?array
    {
        if ($input['tab'] !== 'cash-flow' || ! $report['cfReady']) { return null; }
        $manifest = ['version' => $version, 'schema' => 1, 'verified_at' => time(), 'members' => [], 'journal_index' => [], 'journal_chunks' => [],
            'report' => array_intersect_key($report, array_flip(['cfReady', 'cf', 'cfItems', 'opening', 'closing', 'catalog']))];
        $prefix = 'faros:closing:cash-detail:'.$version.':'.bin2hex(random_bytes(12));
        $bytes = 0;
        foreach ($data['members'] as $member) {
            $cash = []; $cashChunks = []; $journalBatch = []; $journal = []; $journalKey = null;
            $finishJournal = function () use (&$journal, &$journalKey, &$journalBatch, &$manifest, $prefix, &$bytes): void {
                if ($journalKey === null) { return; }
                $journalBatch[$journalKey] = $journal;
                $journal = [];
                if (count($journalBatch) >= 64) { $this->journals($journalBatch, $manifest, $prefix, $bytes); }
            };
            foreach (app(ClosingSource::class)->lines($member, $input['end'], $input['start'], $input['start']) as $line) {
                ClosingDisplay::checkpoint();
                $key = $member['source']->id.':'.$line['journal'];
                if ($key !== $journalKey) { $finishJournal(); $journalKey = $key; }
                $original = $line;
                unset($original['cash_assignments']);
                $journal[] = $original + ['account_name' => $member['accounts'][$line['code']]['name'] ?? ''];
                if (in_array($line['code'], $member['profile']['cash_flow']['cash_accounts'], true)) {
                    $cash[] = $line;
                    if (count($cash) >= 256) {
                        $cashChunks[] = $this->chunk($prefix.':cash:'.count($manifest['members']).':'.count($cashChunks), $cash, $bytes); $cash = [];
                    }
                }
            }
            $finishJournal();
            if ($journalBatch) { $this->journals($journalBatch, $manifest, $prefix, $bytes); }
            if ($cash) { $cashChunks[] = $this->chunk($prefix.':cash:'.count($manifest['members']).':'.count($cashChunks), $cash, $bytes); }
            $manifest['members'][] = ['company' => $member['company']->only(['id', 'company_code']), 'source' => $member['source']->only(['id']),
                'accounts' => array_intersect_key($member['accounts'], array_flip($member['profile']['cash_flow']['cash_accounts'])),
                'profile' => ['cash_flow' => $member['profile']['cash_flow']], 'chunks' => $cashChunks];
        }
        $manifest['bytes'] = $bytes;
        if (strlen(json_encode($manifest, JSON_THROW_ON_ERROR)) > 8 * 1024 * 1024) { throw new DomainException('CLOSING_DETAIL_PROJECTION_SIZE'); }

        return $manifest;
    }

    private function journals(array &$batch, array &$manifest, string $prefix, int &$bytes): void
    {
        $id = count($manifest['journal_chunks']);
        $manifest['journal_chunks'][] = $this->chunk($prefix.':journal:'.$id, $batch, $bytes);
        foreach ($batch as $key => $_) { $manifest['journal_index'][$key] = $id; }
        $batch = [];
    }

    private function chunk(string $key, array $rows, int &$bytes): array
    {
        $json = json_encode($rows, JSON_THROW_ON_ERROR); $bytes += strlen($json);
        if (strlen($json) > 2 * 1024 * 1024 || $bytes > 64 * 1024 * 1024) { throw new DomainException('CLOSING_DETAIL_PROJECTION_SIZE'); }
        Cache::store('file')->put($key, Crypt::encryptString($json), self::TTL);

        return ['key' => $key, 'sha256' => hash('sha256', $json)];
    }

    /** Publish only after ClosingDisplay's final fresh version check. */
    public function publish(array $manifest): void
    {
        Cache::store('file')->put('faros:closing:cash-detail:'.$manifest['version'], Crypt::encryptString(json_encode($manifest, JSON_THROW_ON_ERROR)), self::TTL);
    }

    public function read(string $version, array $input, string $kind, array $filter): ?array
    {
        if ($input['tab'] !== 'cash-flow' || ! in_array($kind, ['detail', 'journal'], true)
            || $kind === 'detail' && ! preg_match('/^(?:item:|group:)/D', $filter['target'] ?? '')) { return null; }
        try {
            $raw = Cache::store('file')->get('faros:closing:cash-detail:'.$version);
            if (! is_string($raw)) { return null; }
            $m = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
            if (($m['version'] ?? null) !== $version || ($m['schema'] ?? null) !== 1 || ($m['verified_at'] ?? 0) > time() || ($m['verified_at'] ?? 0) < time() - self::TTL) { return null; }
            if ($kind === 'journal') {
                $key = $filter['journal_source'].':'.$filter['journal'];
                if (! isset($m['journal_index'][$key])) { throw new DomainException('CLOSING_JOURNAL_UNAVAILABLE'); }
                $chunk = $this->decode($m['journal_chunks'][$m['journal_index'][$key]]);
                if ($chunk === null) { return null; }

                return ['rows' => $chunk[$key], 'read_only' => true];
            }
            $members = [];
            foreach ($m['members'] as $member) {
                $lines = [];
                foreach ($member['chunks'] as $chunk) {
                    $rows = $this->decode($chunk);
                    if ($rows === null) { return null; }
                    array_push($lines, ...$rows);
                }
                $member['company'] = (new Company)->forceFill($member['company']);
                $member['source'] = (new SapDataSource)->forceFill($member['source']);
                $member['detail_lines'] = $lines;
                $members[] = $member;
            }

            return app(ClosingDetail::class)->page(['members' => $members], $m['report'], $input, $filter);
        } catch (DecryptException|\JsonException) { return null; }
    }

    private function decode(array $chunk): ?array
    {
        $raw = Cache::store('file')->get($chunk['key']);
        if (! is_string($raw)) { return null; }
        $json = Crypt::decryptString($raw);
        if (! hash_equals($chunk['sha256'], hash('sha256', $json))) { return null; }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
