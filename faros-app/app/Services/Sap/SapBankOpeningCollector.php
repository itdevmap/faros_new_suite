<?php

namespace App\Services\Sap;

use App\Models\{BankAccount, SapSnapshotRow};
use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\{SapActivityWindow, SnapshotEvidence};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{Crypt, Storage};

/** Stream original SAP journals in bounded monthly windows; never post or load all history in RAM. */
class SapBankOpeningCollector
{
    /** Balance is SAP CurrTotal (local currency only); never substitute it directly for historical closing. */
    private function nativeAnchor(SapClient $client, $source, array $balances): ?array
    {
        $local=app(SapLocalCurrency::class)->resolve($source);
        foreach ($balances as $item) { if (!$local || $item['currency']!==$local) { return null; } }
        $rows=[];
        foreach ($balances as $item) {
                $row=$client->bankAccountBalance($source,$item['coa']);
                if ($row===null) { return null; }
                $key=$local.'|'.($row['Code']??'');
                if (!isset($balances[$key])) { continue; }
                $currency=$row['AcctCurrency']??$row['Currency']??null;
                if (!in_array($currency,[$local,'##'],true) || !array_key_exists('Balance',$row)) { return null; }
                if (isset($row['AcctCurrency'],$row['Currency']) && $row['AcctCurrency']!==$row['Currency']) { throw new DomainException('SAP_BANK_GL_CURRENCY_UNPROVEN'); }
                $rows[$key]=['coa'=>$row['Code'],'currency'=>$local,'balance'=>D::of($row['Balance'],'sap')];
        }
        ksort($rows);
        return count($rows)===count($balances)?$rows:null;
    }

    public function collect(SapClient $client, array $context, string $archive, callable $progress): array
    {
        $snapshot = $context['snapshot']; $source = $context['source'];
        $start = app(SapActivityWindow::class)->start($context); $end = $snapshot->period_end;
        $verifiedThrough = $context['opening_verified_through'] ?? $end;
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $verifiedThrough);
        if (! $parsed || $parsed->format('Y-m-d') !== $verifiedThrough || $verifiedThrough < $start || $verifiedThrough > $end) { throw new DomainException('SAP_BANK_GL_COMPARISON_DATE'); }
        $accounts = BankAccount::where('company_id', $source->company_id)->where('sap_data_source_id', $source->id)
            ->where('environment', $source->environment)->where('is_active', true)->whereNotNull('gl_account')->orderBy('id')->get();
        if ($accounts->isEmpty()) { throw new DomainException('SAP_BANK_GL_MAPPING_REQUIRED'); }
        $coa = []; $expected = [];
        // Original period rows must still match SAP, so a fresh opening cannot be mixed with changed old activity.
        foreach (SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->whereIn('object_type', ['ChartOfAccounts', 'JournalEntries'])->orderBy('id')->lazyById(50) as $row) {
            $p = $row->payload;
            if (! hash_equals($row->version_hash, hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)))) { throw new DomainException('SAP_BANK_GL_SNAPSHOT_INTEGRITY'); }
            if ($row->object_type === 'ChartOfAccounts') { $coa[$p['Code']] = $p; }
            elseif (substr($p['ReferenceDate'], 0, 10) >= $start && substr($p['ReferenceDate'], 0, 10) <= $verifiedThrough) { $expected[(string)$p['JdtNum']] = $row->version_hash; }
        }
        $balances = [];
        foreach ($accounts as $a) {
            $c = $coa[$a->gl_account] ?? null; $currency = $c['AcctCurrency'] ?? $c['Currency'] ?? null;
            if (! $c || ! in_array($currency, [$a->currency_code, '##'], true)
                || isset($c['AcctCurrency'], $c['Currency']) && $c['AcctCurrency'] !== $c['Currency']) { throw new DomainException('SAP_BANK_GL_CURRENCY_UNPROVEN'); }
            $balances[$a->currency_code.'|'.$a->gl_account] = ['coa' => $a->gl_account, 'currency' => $a->currency_code, 'opening' => '0.0000'];
        }
        $native=$this->nativeAnchor($client,$source,$balances);
        if ($native!==null) { $archive=dirname($archive).'/anchor-journals.enc'; }
        $firstJournal=$client->firstJournalDate($source);
        $lastJournal=$native!==null?$client->lastJournalDate($source):null;
        $first=$native!==null?$start:$firstJournal;
        $readEnd=$native!==null?($lastJournal??$end):$end;
        if ($native!==null) { foreach ($balances as $key=>&$item) { $item['opening']=$native[$key]['balance']; } unset($item); }
        if ($expected && ($firstJournal === null || $firstJournal > $end)) { throw new DomainException('SAP_FIRST_JOURNAL_INCONSISTENT'); }
        if ($native!==null && $lastJournal===null) { foreach($native as $item) { if(D::cmp($item['balance'],'0')!==0)throw new DomainException('SAP_FIRST_JOURNAL_INCONSISTENT'); } }
        $tmp = tmpfile(); if ($tmp === false) { throw new DomainException('SAP_BUFFER_UNAVAILABLE'); }
        $count = $bytes = 0; $seen = []; $actual = []; $earliest = null; $chunks = [];
        $pageSize = config('sap.page_size');
        config(['sap.page_size' => 100]);
        try {
            $began = microtime(true); $cursor = $first;
            $identity = [$snapshot->id, $snapshot->content_hash, $source->id, $source->version, $source->company_id,
                $source->environment, $source->company_db, $start, $end, app(SapLocalCurrency::class)->resolve($source), array_keys($balances), $first, $native, $readEnd];
            $prior = AuditEvent::where('action','bank.gl_opening_checkpoint')->where('entity_id',$snapshot->id)->orderByDesc('sequence')->first();
            if ($prior && app(AuditTrailService::class)->authenticate($prior->id)) {
                $priorRun=$prior->after_data['entity_ids']['run_id']??''; $through=$prior->after_data['label']??'';
                if (\Illuminate\Support\Str::isUuid($priorRun) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$through)) {
                    $file=dirname(dirname($archive)).'/'.$priorRun.'/checkpoint-'.$through.'.enc';
                    $encrypted=Storage::disk('local')->get($file);
                    if (is_string($encrypted) && hash_equals($prior->after_data['checksum']??'',hash('sha256',$encrypted))) {
                        $cp=json_decode(gzdecode(Crypt::decryptString($encrypted)),true,512,JSON_THROW_ON_ERROR);
                        if (($cp['identity']??null)===$identity && is_file(Storage::disk('local')->path($cp['archive']))) {
                            $in=Storage::disk('local')->readStream($cp['archive']); $hash=hash_init('sha256'); $remaining=$cp['bytes'];
                            while ($remaining>0 && !feof($in)) { $part=fread($in,min(1048576,$remaining)); $remaining-=strlen($part); hash_update($hash,$part); fwrite($tmp,$part); }
                            fclose($in);
                            if ($remaining===0 && hash_equals($cp['archive_sha256'],hash_final($hash))) {
                                foreach (['count','bytes','seen','actual','earliest','chunks','balances','cursor'] as $name) { $$name=$cp[$name]; }
                            } else { ftruncate($tmp,0); rewind($tmp); }
                        }
                    }
                }
            }
            while ($cursor !== null && $cursor <= $readEnd) {
                $date = new \DateTimeImmutable($cursor);
                $last = min($date->modify('last day of this month')->format('Y-m-d'), $readEnd);
                $chunkCount = 0;
                foreach ($client->pages($source, 'JournalEntries', $cursor, $last, fn () => null) as $page) {
                    foreach ($page as $je) {
                        if (microtime(true)-$began > 540) { throw new DomainException('SAP_BANK_GL_HISTORY_TIMEOUT'); }
                        if (++$count > 200000) { throw new DomainException('SAP_BANK_GL_HISTORY_LIMIT'); }
                        $posting = substr($je['ReferenceDate'], 0, 10); $id = (string)$je['JdtNum'];
                        if (! ctype_digit($id) || ! is_array($je['JournalEntryLines'] ?? null)) { throw new DomainException('SAP_BANK_GL_JOURNAL_INVALID'); }
                        if (isset($seen[$id])) { throw new DomainException('SAP_DUPLICATE_OR_INVALID_KEY'); }
                        $seen[$id] = true;
                        $earliest = $earliest === null ? $posting : min($earliest, $posting);
                        $json = json_encode($je, JSON_THROW_ON_ERROR);
                        if ($posting >= $start && $posting <= $end) { $actual[$id] = hash('sha256', $json); }
                        if ($native!==null || $posting<$start) {
                            $lineIds = [];
                            foreach ($je['JournalEntryLines'] as $line) {
                                $lineId = $line['Line_ID'] ?? null;
                                if (! is_int($lineId) || $lineId < 0 || isset($lineIds[$lineId])) { throw new DomainException('SAP_BANK_GL_JOURNAL_INVALID'); }
                                $lineIds[$lineId] = true;
                                foreach ($balances as &$balance) {
                                    if (($line['AccountCode'] ?? null) !== $balance['coa']) { continue; }
                                    $local = app(SapLocalCurrency::class)->resolve($source);
                                    if (! is_string($local) || $local === '') { throw new DomainException('SAP_BANK_GL_LOCAL_CURRENCY_REQUIRED'); }
                                    $fc = $balance['currency'] !== $local;
                                    if ($fc && ($line['FCCurrency'] ?? null) !== $balance['currency']) { throw new DomainException('SAP_BANK_GL_CURRENCY_UNPROVEN'); }
                                    $debit = D::of($line[$fc ? 'FCDebit' : 'Debit'] ?? null, 'sap', false);
                                    $credit = D::of($line[$fc ? 'FCCredit' : 'Credit'] ?? null, 'sap', false);
                                    if (D::cmp($debit, '0') && D::cmp($credit, '0')) { throw new DomainException('SAP_BANK_GL_JOURNAL_INVALID'); }
                                    $movement=D::sub($debit,$credit);
                                    $balance['opening'] = $native!==null?D::sub($balance['opening'],$movement):D::add($balance['opening'],$movement);
                                }
                                unset($balance);
                            }
                        }
                        $encrypted = Crypt::encryptString(gzencode($json, 6))."\n"; $bytes += strlen($encrypted);
                        if ($bytes > config('sap.max_buffer_bytes') || fwrite($tmp, $encrypted) !== strlen($encrypted)) { throw new DomainException('SAP_BUFFER_LIMIT'); }
                        $chunkCount++;
                    }
                    $progress($last, $first, $readEnd, $count);
                }
                $chunks[] = ['start' => $cursor, 'end' => $last, 'records' => $chunkCount];
                $cursor = (new \DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
                rewind($tmp);
                if (!Storage::disk('local')->put($archive,$tmp)) { throw new DomainException('SAP_BUFFER_UNAVAILABLE'); }
                fseek($tmp,0,SEEK_END);
                $cp=compact('identity','count','bytes','seen','actual','earliest','chunks','balances','cursor','archive');
                $cp['archive_sha256']=hash_file('sha256',Storage::disk('local')->path($archive));
                $encoded=Crypt::encryptString(gzencode(json_encode($cp,JSON_THROW_ON_ERROR),6));
                if (!Storage::disk('local')->put(dirname($archive).'/checkpoint-'.$last.'.enc',$encoded)) { throw new DomainException('SAP_BUFFER_UNAVAILABLE'); }
                app(AuditTrailService::class)->append('bank','bank.gl_opening_checkpoint','sap_snapshot',$snapshot->id,
                    $context['opening_actor_id']??null,$source->company_id,after:['checksum'=>hash('sha256',$encoded),'label'=>$last,'entity_ids'=>['run_id'=>$context['opening_run_id']], 'counts'=>['journals'=>$count]]);
                if ($cursor<=$readEnd && microtime(true)-$began>config('sap.bank_gl_slice_seconds',90)) { throw new DomainException('SAP_BANK_GL_CONTINUE'); }
            }
            // Reconstruct the requested historical prefix from the authenticated complete
            // archive, including when a full-period checkpoint is resumed. Later journals
            // remain in the archive/native reverse calculation, never in an earlier cutoff.
            $unrelatedJournals = 0;
            if ($verifiedThrough < $end || array_diff_key($actual, $expected)) {
                $actual = [];
                $bankCodes = array_fill_keys(array_column($balances, 'coa'), true);
                rewind($tmp);
                while (($line = fgets($tmp)) !== false) {
                    $json = gzdecode(Crypt::decryptString(trim($line)));
                    $row = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                    $date = substr($row['ReferenceDate'], 0, 10);
                    if ($date < $start || $date > $verifiedThrough) { continue; }
                    $id = (string) $row['JdtNum'];
                    // A new journal outside all mapped bank COAs cannot change
                    // the opening or movement for any account in this proof.
                    if (! isset($expected[$id]) && $row['JournalEntryLines']
                        && ! array_any($row['JournalEntryLines'], fn ($line) => ! is_string($line['AccountCode'] ?? null) || $line['AccountCode'] === '' || isset($bankCodes[$line['AccountCode']]))) {
                        $unrelatedJournals++;
                        continue;
                    }
                    $actual[$id] = hash('sha256', $json);
                }
            }
            ksort($expected, SORT_NUMERIC); ksort($actual, SORT_NUMERIC);
            if ($expected !== $actual) { throw new DomainException('SAP_BANK_GL_PERIOD_CHANGED'); }
            if ($native!==null) {
                if ($native!==$this->nativeAnchor($client,$source,$balances) || $lastJournal!==$client->lastJournalDate($source)) { throw new DomainException('SAP_BANK_GL_SOURCE_CHANGED'); }
            } elseif ($first !== $client->firstJournalDate($source) || $first !== $earliest && $first !== null && $first <= $end) { throw new DomainException('SAP_FIRST_JOURNAL_INCONSISTENT'); }
            rewind($tmp);
            if (! Storage::disk('local')->put($archive, $tmp)) { throw new DomainException('SAP_BUFFER_UNAVAILABLE'); }
            return ['schema' => 1, 'company_id' => $source->company_id, 'source_id' => $source->id, 'source_version' => $source->version,
                'environment' => $source->environment, 'company_db' => $source->company_db, 'snapshot_id' => $snapshot->id,
                'local_currency' => app(SapLocalCurrency::class)->resolve($source),
                'snapshot_hash' => $snapshot->content_hash, 'activity_start' => $start, 'cutoff' => $verifiedThrough, 'snapshot_cutoff' => $end,
                'first_journal_date' => $firstJournal, 'collected_at' => gmdate('c'), 'balances' => $balances,
                'basis'=>$native!==null?'native_local_coa_less_all_later_journals':'first_journal_through_cutoff', 'native_anchor'=>$native, 'latest_posting_date'=>$lastJournal,
                'chunks' => $chunks, 'records' => $count, 'period_verified' => true,
                'period_verified_through' => $verifiedThrough, 'verified_journal_count' => count($expected), 'additional_nonbank_journals' => $unrelatedJournals,
                'archive_format' => 'encrypted-gzip-jsonl', 'archive' => $archive, 'archive_sha256' => hash_file('sha256', Storage::disk('local')->path($archive))];
        } finally { config(['sap.page_size'=>$pageSize]); fclose($tmp); }
    }
}
